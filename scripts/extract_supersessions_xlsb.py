import os
import sys
import pandas as pd


def parse_xlsb(file_path: str, output_dir: str) -> None:
    if not os.path.exists(file_path):
        print(f"Error: File {file_path} not found.")
        sys.exit(1)

    os.makedirs(output_dir, exist_ok=True)
    supersessions_out = os.path.join(output_dir, "supersessions_export.csv")
    ccodes_out = os.path.join(output_dir, "ccodes_export.csv")

    print(f"Parsing {file_path} -> {output_dir}")

    try:
        from pyxlsb import open_workbook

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

        with open_workbook(file_path) as wb:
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
                        df_chunk = pd.DataFrame(chunk, columns=headers)
                        actual_cols = [c for c in cols_to_keep if c in df_chunk.columns]
                        if actual_cols:
                            df_chunk = df_chunk[actual_cols]
                        if "FromPart" in df_chunk.columns and "ToPart" in df_chunk.columns:
                            df_chunk = df_chunk.dropna(subset=["FromPart", "ToPart"])
                        df_chunk.to_csv(supersessions_out, mode="a", header=False, index=False)
                        total_rows += len(df_chunk)
                        chunk = []
                        print(f"Processed chunk, total {total_rows} rows.")

                if chunk:
                    df_chunk = pd.DataFrame(chunk, columns=headers)
                    actual_cols = [c for c in cols_to_keep if c in df_chunk.columns]
                    if actual_cols:
                        df_chunk = df_chunk[actual_cols]
                    if "FromPart" in df_chunk.columns and "ToPart" in df_chunk.columns:
                        df_chunk = df_chunk.dropna(subset=["FromPart", "ToPart"])
                    df_chunk.to_csv(supersessions_out, mode="a", header=False, index=False)
                    total_rows += len(df_chunk)

        print(f"MAIN sheet exported successfully ({total_rows} rows).")

        df_ccode = pd.read_excel(
            file_path,
            engine="pyxlsb",
            sheet_name="C-Code",
            usecols=["Code", "Description", "Unnamed: 2"],
        )
        df_ccode = df_ccode.dropna(subset=["Code"])
        df_ccode = df_ccode.rename(columns={"Unnamed: 2": "Status Description"})
        df_ccode.to_csv(ccodes_out, index=False)
        print(f"C-Code sheet exported successfully ({len(df_ccode)} rows).")

    except Exception as e:
        print(f"Error during parsing: {e}")
        sys.exit(1)


if __name__ == "__main__":
    if len(sys.argv) < 3:
        print("Usage: python extract_supersessions_xlsb.py <path_to_xlsb> <output_dir>")
        sys.exit(1)

    parse_xlsb(sys.argv[1], sys.argv[2])
