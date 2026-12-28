import json
import os
import re
import sys
import pandas as pd


def normalize_part(val) -> str:
    if val is None:
        return ""
    return re.sub(r"[^A-Z0-9]", "", str(val).upper())


def write_meta(output_dir: str, meta: dict) -> None:
    meta_path = os.path.join(output_dir, "import_meta.json")
    with open(meta_path, "w", encoding="utf-8") as f:
        json.dump(meta, f, indent=2)


def extract_cv(wb, file_path: str, output_dir: str) -> None:
    supersessions_out = os.path.join(output_dir, "supersessions_export.csv")
    ccodes_out = os.path.join(output_dir, "ccodes_export.csv")
    total_rows = 0
    cols_to_keep = [
        "FromPart",
        "ToPart",
        "Code",
        "Concat",
        "Qty0",
        "Qty1",
        "Len",
        "Validity",
        "Source",
        "Input",
    ]

    with wb.get_sheet("MAIN") as sheet:
        chunk = []
        headers = []

        for idx, row in enumerate(sheet.rows()):
            row_data = [item.v for item in row]
            if idx == 0:
                while row_data and (row_data[-1] is None or str(row_data[-1]).strip() == ""):
                    row_data.pop()
                headers = row_data
                actual_cols = [c for c in cols_to_keep if c in headers]
                pd.DataFrame(columns=actual_cols).to_csv(supersessions_out, index=False)
                continue

            if not any(row_data):
                continue

            if len(row_data) < len(headers):
                row_data.extend([None] * (len(headers) - len(row_data)))
            elif len(row_data) > len(headers):
                row_data = row_data[: len(headers)]

            chunk.append(row_data)

            if len(chunk) >= 50000:
                total_rows += _flush_cv_chunk(chunk, headers, cols_to_keep, supersessions_out)
                chunk = []
                print(f"Processed CV chunk, total {total_rows} rows.")

        if chunk:
            total_rows += _flush_cv_chunk(chunk, headers, cols_to_keep, supersessions_out)

    print(f"CV MAIN sheet exported successfully ({total_rows} rows).")

    c_count = 0
    if "C-Code" in wb.sheets:
        df_ccode = pd.read_excel(
            file_path,
            engine="pyxlsb",
            sheet_name="C-Code",
            usecols=["Code", "Description", "Unnamed: 2"],
        )
        df_ccode = df_ccode.dropna(subset=["Code"])
        df_ccode = df_ccode.rename(columns={"Unnamed: 2": "Status Description"})
        df_ccode.to_csv(ccodes_out, index=False)
        c_count = len(df_ccode)
        print(f"C-Code sheet exported successfully ({c_count} rows).")

    write_meta(
        output_dir,
        {
            "catalog": "cv",
            "source_tag": "DCVI",
            "rows": total_rows,
            "c_codes": c_count,
            "input": os.path.basename(file_path),
        },
    )


def _flush_cv_chunk(chunk, headers, cols_to_keep, out_path: str) -> int:
    df_chunk = pd.DataFrame(chunk, columns=headers)
    actual_cols = [c for c in cols_to_keep if c in df_chunk.columns]
    if actual_cols:
        df_chunk = df_chunk[actual_cols]
    if "FromPart" in df_chunk.columns and "ToPart" in df_chunk.columns:
        df_chunk = df_chunk.dropna(subset=["FromPart", "ToPart"])
        df_chunk["FromPart"] = df_chunk["FromPart"].map(normalize_part)
        df_chunk["ToPart"] = df_chunk["ToPart"].map(normalize_part)
        df_chunk = df_chunk[
            (df_chunk["FromPart"] != "")
            & (df_chunk["ToPart"] != "")
            & (df_chunk["FromPart"] != df_chunk["ToPart"])
        ]
    df_chunk.to_csv(out_path, mode="a", header=False, index=False)
    return len(df_chunk)


def extract_pc(wb, file_path: str, output_dir: str) -> None:
    supersessions_out = os.path.join(output_dir, "supersessions_export.csv")
    stale_ccodes = os.path.join(output_dir, "ccodes_export.csv")
    if os.path.exists(stale_ccodes):
        os.unlink(stale_ccodes)

    coded: dict[tuple[str, str], tuple[str, str, str]] = {}
    uncoded: dict[tuple[str, str], tuple[str, str]] = {}
    raw_rows = 0
    self_loops = 0
    empty_rows = 0

    with wb.get_sheet("Database") as sheet:
        for idx, row in enumerate(sheet.rows()):
            if idx == 0:
                continue
            raw_rows += 1
            vals = [item.v for item in row]
            while len(vals) < 5:
                vals.append(None)

            orig, sup, desc, code, strat = vals[:5]
            nf = normalize_part(orig)
            nt = normalize_part(sup)
            if not nf or not nt:
                empty_rows += 1
                continue
            if nf == nt:
                self_loops += 1
                continue

            c_code = str(code).strip().upper() if code is not None and str(code).strip() != "" else ""
            desc_str = str(desc).strip()[:255] if desc is not None else ""
            use_up = str(strat).strip().upper() if strat is not None and str(strat).strip() != "" else ""

            if c_code:
                coded[(nf, nt)] = (c_code, desc_str, use_up)
            else:
                uncoded.setdefault((nf, nt), (desc_str, use_up))

    # Drop uncoded rows that duplicate a coded edge or act as reverse NEW -> OLD pointers.
    orphan_uncoded: dict[tuple[str, str], tuple[str, str]] = {}
    dropped_reverse = 0
    dropped_dup_coded = 0
    for pair, val in uncoded.items():
        if pair in coded:
            dropped_dup_coded += 1
            continue
        if (pair[1], pair[0]) in coded:
            dropped_reverse += 1
            continue
        orphan_uncoded[pair] = val

    input_name = os.path.basename(file_path)
    cols = ["FromPart", "ToPart", "Code", "Concat", "Qty0", "Qty1", "Len", "Validity", "Source", "Input"]

    import csv

    written = 0
    with open(supersessions_out, "w", newline="", encoding="utf-8") as f:
        writer = csv.writer(f)
        writer.writerow(cols)
        for (nf, nt), (c_code, desc_str, use_up) in coded.items():
            validity = f"Use-Up: {use_up}" if use_up else "Valid"
            writer.writerow([nf, nt, c_code, desc_str, 1, 1, len(nt), validity, "IIDI_PC", input_name])
            written += 1
        for (nf, nt), (desc_str, use_up) in orphan_uncoded.items():
            validity = f"Use-Up: {use_up}" if use_up else "Valid"
            writer.writerow([nf, nt, "", desc_str, 1, 1, len(nt), validity, "IIDI_PC", input_name])
            written += 1

    print(
        f"PC Database sheet exported: raw={raw_rows}, written={written}, "
        f"coded={len(coded)}, orphan_uncoded={len(orphan_uncoded)}, "
        f"dropped_reverse={dropped_reverse}, dropped_dup_coded={dropped_dup_coded}, "
        f"self_loops={self_loops}, empty={empty_rows}"
    )

    write_meta(
        output_dir,
        {
            "catalog": "pc",
            "source_tag": "IIDI_PC",
            "rows": written,
            "raw_rows": raw_rows,
            "coded_rows": len(coded),
            "orphan_uncoded_rows": len(orphan_uncoded),
            "dropped_reverse_rows": dropped_reverse,
            "self_loops": self_loops,
            "input": input_name,
        },
    )


def parse_xlsb(file_path: str, output_dir: str) -> None:
    if not os.path.exists(file_path):
        print(f"Error: File {file_path} not found.")
        sys.exit(1)

    os.makedirs(output_dir, exist_ok=True)
    print(f"Parsing {file_path} -> {output_dir}")

    try:
        from pyxlsb import open_workbook

        with open_workbook(file_path) as wb:
            print(f"Detected sheets: {wb.sheets}")
            if "MAIN" in wb.sheets:
                extract_cv(wb, file_path, output_dir)
            elif "Database" in wb.sheets:
                extract_pc(wb, file_path, output_dir)
            else:
                raise ValueError(
                    f"Unsupported XLSB format. Expected sheet 'MAIN' (CV/DCVI) or 'Database' (PC/IIDI), got {wb.sheets}"
                )
    except Exception as e:
        print(f"Error during parsing: {e}")
        sys.exit(1)


if __name__ == "__main__":
    if len(sys.argv) < 3:
        print("Usage: python extract_supersessions_xlsb.py <path_to_xlsb> <output_dir>")
        sys.exit(1)

    parse_xlsb(sys.argv[1], sys.argv[2])
