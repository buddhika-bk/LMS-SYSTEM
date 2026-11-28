import sys

from .ingestion import MAX_PDF_BYTES, InvalidDocument, extract_pdf


def main() -> int:
    try:
        result = extract_pdf(sys.stdin.buffer.read(MAX_PDF_BYTES + 1))
    except InvalidDocument as error:
        sys.stdout.buffer.write(str(error).encode("utf-8"))
        return 2
    sys.stdout.buffer.write(result.model_dump_json().encode("utf-8"))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
