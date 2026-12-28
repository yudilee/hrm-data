#!/usr/bin/env python3
"""Import stock movement archive from DMS FoxPro folders into hrm_data.

Sources per branch folder (e.g. ``HRMSBY PC``):
  * etstYYMM.dbf  monthly closing stock per part + gudang (only non-zero qty kept)
  * etd250.dbf    outbound part invoice lines (DMS stock OUT detail)

Usage inside the app container (omitting --from/--to imports all available months, e.g. Dec 2020 - Oct 2026):
  /opt/venv/bin/python scripts/import_dms_stock.py --path "/var/www/html/vehicle history" --fresh
  /opt/venv/bin/python scripts/import_dms_stock.py --path ".../vehicle history" --sources "HRMSBY PC"
  /opt/venv/bin/python scripts/import_dms_stock.py --path "..." --from 2025-10 --to 2026-10

Tables must exist first: php artisan migrate --force
"""
import argparse
import os
import re
import sys
from datetime import date, datetime

import dbfread.field_parser
import mysql.connector
from dbfread import DBF
from tqdm import tqdm

original_parseN = dbfread.field_parser.FieldParser.parseN


def robust_parseN(self, field, data):
    try:
        clean_data = data.replace(b"\x00", b"").strip()
        if not clean_data:
            return 0
        try:
            return int(clean_data)
        except ValueError:
            return float(clean_data.replace(b",", b"."))
    except Exception:
        return 0


dbfread.field_parser.FieldParser.parseN = robust_parseN

DB_HOST = os.getenv("DB_HOST", "127.0.0.1")
DB_PORT = int(os.getenv("DB_PORT", "3306"))
DB_PASSWORD = os.getenv("DB_PASSWORD")
DB_CONFIG = {
    "host": DB_HOST,
    "port": DB_PORT,
    "user": os.getenv("DB_USERNAME", "sail"),
    "password": DB_PASSWORD,
    "database": os.getenv("DB_DATABASE", "hrm_data"),
}


def clean_str(value):
    if value is None:
        return None
    text = str(value).strip()
    return text if text else None


def clean_num(value, default=0.0):
    if value is None:
        return default
    try:
        return float(value)
    except Exception:
        try:
            return float(str(value).replace(",", "."))
        except Exception:
            return default


def clean_date(value):
    if isinstance(value, (date, datetime)):
        year = value.year
        if year > 2050 or (0 < year < 1970):
            try:
                value = value.replace(year=2000 + (year % 100))
            except ValueError:
                pass
        return value.strftime("%Y-%m-%d")
    return None


def period_from_filename(name):
    match = re.match(r"^etst(\d{2})(\d{2})\.dbf$", name, re.IGNORECASE)
    if not match:
        return None
    yy, mm = int(match.group(1)), int(match.group(2))
    if not 1 <= mm <= 12:
        return None
    return f"{2000 + yy:04d}-{mm:02d}"


def import_balances(conn, source, source_dir, args):
    files = []
    for fname in os.listdir(source_dir):
        period = period_from_filename(fname)
        if not period:
            continue
        if args.start and period < args.start:
            continue
        if args.end and period > args.end:
            continue
        files.append((period, fname))
    files.sort()

    cursor = conn.cursor()
    sql = (
        "INSERT INTO stock_monthly_balances "
        "(source, period, warehouse, part_code, description, qty, sale_price, cost_price, line_class) "
        "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s) "
        "ON DUPLICATE KEY UPDATE description=VALUES(description), qty=VALUES(qty), "
        "sale_price=VALUES(sale_price), cost_price=VALUES(cost_price), line_class=VALUES(line_class)"
    )
    batch = []
    total_nonzero = 0
    for period, fname in files:
        path = os.path.join(source_dir, fname)
        db = DBF(path, load=False, char_decode_errors="ignore")
        kept = 0
        for row in db:
            qty = clean_num(row.get("QSTCK"))
            if abs(qty) < 0.0005:
                continue
            part_code = clean_str(row.get("CPART"))
            if not part_code:
                continue
            batch.append(
                (
                    source,
                    period,
                    clean_str(row.get("AL")) or "",
                    part_code,
                    clean_str(row.get("EDESC")),
                    qty,
                    clean_num(row.get("PSALSP")),
                    clean_num(row.get("ACOSTP")),
                    clean_str(row.get("LINECLS")),
                )
            )
            kept += 1
            total_nonzero += 1
            if len(batch) >= args.batch_size:
                cursor.executemany(sql, batch)
                conn.commit()
                batch = []
        print(f"[{source}] etst {period}: {kept} non-zero rows", flush=True)
    if batch:
        cursor.executemany(sql, batch)
        conn.commit()
    cursor.close()
    return len(files), total_nonzero


def import_outbound(conn, source, source_dir, args):
    path = os.path.join(source_dir, "etd250.dbf")
    if not os.path.isfile(path):
        # case-insensitive fallback
        candidate = next((f for f in os.listdir(source_dir) if f.lower() == "etd250.dbf"), None)
        if not candidate:
            print(f"[{source}] etd250.dbf not found, skipping outbound", flush=True)
            return 0
        path = os.path.join(source_dir, candidate)

    cursor = conn.cursor()
    if not args.fresh:
        if args.start or args.end:
            clauses = ["source=%s"]
            params = [source]
            if args.start:
                clauses.append("period >= %s")
                params.append(args.start)
            if args.end:
                clauses.append("period <= %s")
                params.append(args.end)
            cursor.execute(f"DELETE FROM stock_outbound_lines WHERE {' AND '.join(clauses)}", tuple(params))
        else:
            cursor.execute("DELETE FROM stock_outbound_lines WHERE source=%s", (source,))
        conn.commit()

    sql = (
        "INSERT INTO stock_outbound_lines "
        "(source, invoice_no, invoice_date, doc_date, period, job_no, voucher_no, part_code, description, "
        "qty, price_unit, discount, fifo_cost) "
        "VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)"
    )
    db = DBF(path, load=False, char_decode_errors="ignore")
    batch = []
    kept = 0
    with tqdm(total=len(db), desc=f"[{source}] ETD250", unit="rec") as pbar:
        for row in db:
            pbar.update(1)
            qty = clean_num(row.get("QRECV"))
            if abs(qty) < 0.0005:
                continue
            part_code = clean_str(row.get("CPART"))
            if not part_code:
                continue
            invoice_date = clean_date(row.get("DINVN"))
            doc_date = clean_date(row.get("DVCHR"))
            eff_date = doc_date or invoice_date
            period = eff_date[:7] if eff_date else None
            if args.start and (period is None or period < args.start):
                continue
            if args.end and (period is None or period > args.end):
                continue
            price = clean_num(row.get("PSALES"))
            if price == 0:
                price = clean_num(row.get("ASPPRC"))
            batch.append(
                (
                    source,
                    clean_str(row.get("CINVN")),
                    invoice_date,
                    doc_date,
                    period,
                    clean_str(row.get("CJOBN")),
                    clean_str(row.get("CVCHR")),
                    part_code,
                    clean_str(row.get("EDESC")),
                    qty,
                    price,
                    clean_num(row.get("ADISCG")),
                    clean_num(row.get("AFIFO")),
                )
            )
            kept += 1
            if len(batch) >= args.batch_size:
                cursor.executemany(sql, batch)
                conn.commit()
                batch = []
    if batch:
        cursor.executemany(sql, batch)
        conn.commit()
    cursor.close()
    return kept


def main():
    parser = argparse.ArgumentParser(description="Import DMS FoxPro stock movement archive")
    parser.add_argument("--path", default="/var/www/html/vehicle history", help="Folder containing <SOURCE> subfolders")
    parser.add_argument("--sources", default="", help="Comma separated source folder names (default: all subfolders)")
    parser.add_argument("--from", dest="start", default="", help="Earliest period YYYY-MM")
    parser.add_argument("--to", dest="end", default="", help="Latest period YYYY-MM")
    parser.add_argument("--fresh", action="store_true", help="Delete existing stock rows for each source before importing")
    parser.add_argument("--skip-outbound", action="store_true", help="Only import monthly balances")
    parser.add_argument("--skip-balances", action="store_true", help="Only import outbound lines")
    parser.add_argument("--batch-size", type=int, default=2000)
    args = parser.parse_args()

    if not DB_PASSWORD:
        print("Error: DB_PASSWORD environment variable is required.")
        sys.exit(1)
    if args.start and not re.match(r"^\d{4}-\d{2}$", args.start):
        print("Error: --from must be YYYY-MM")
        sys.exit(1)
    if args.end and not re.match(r"^\d{4}-\d{2}$", args.end):
        print("Error: --to must be YYYY-MM")
        sys.exit(1)

    base_path = args.path
    if not os.path.isdir(base_path):
        print(f"Error: path not found: {base_path}")
        sys.exit(1)

    requested = [s.strip() for s in args.sources.split(",") if s.strip()]
    sources = requested or sorted(
        d for d in os.listdir(base_path)
        if os.path.isdir(os.path.join(base_path, d)) and d.upper() not in ("FILE_DBF", "LOGS")
    )

    conn = mysql.connector.connect(**DB_CONFIG)
    try:
        for source in sources:
            source_dir = os.path.join(base_path, source)
            if not os.path.isdir(source_dir):
                print(f"[{source}] folder not found, skipped")
                continue
            print(f"=== {source} ===", flush=True)
            if args.fresh:
                cursor = conn.cursor()
                cursor.execute("DELETE FROM stock_monthly_balances WHERE source=%s", (source,))
                cursor.execute("DELETE FROM stock_outbound_lines WHERE source=%s", (source,))
                conn.commit()
                cursor.close()
            if not args.skip_balances:
                file_count, row_count = import_balances(conn, source, source_dir, args)
                print(f"[{source}] balances: {file_count} month file(s), {row_count} row(s)", flush=True)
            if not args.skip_outbound:
                count = import_outbound(conn, source, source_dir, args)
                print(f"[{source}] outbound: {count} line(s)", flush=True)
        print("Stock movement import completed successfully.", flush=True)
    finally:
        conn.close()


if __name__ == "__main__":
    main()
