#!/usr/bin/env python3
"""Build a Nextcloud-installable ZIP from this repository's app sources."""

from pathlib import Path
from xml.etree import ElementTree
from zipfile import ZIP_DEFLATED, ZipFile


ROOT = Path(__file__).resolve().parents[1]
APP_ID = "agtkalender"
APP_DIRS = ("appinfo", "css", "img", "js", "lib", "templates")
APP_FILES = ("README.md", "CHANGELOG.md", "LICENSE")


def main() -> None:
    info = ElementTree.parse(ROOT / "appinfo" / "info.xml").getroot()
    if info.findtext("id") != APP_ID:
        raise SystemExit("The app ID does not match the ZIP's root directory")
    version = info.findtext("version")
    if not version or not all(part.isdigit() for part in version.split(".")):
        raise SystemExit("Missing or invalid app version")

    output = ROOT / "dist" / f"{APP_ID}-nextcloud35-v{version}.zip"
    output.parent.mkdir(exist_ok=True)
    with ZipFile(output, "w", ZIP_DEFLATED) as archive:
        for directory in APP_DIRS:
            for path in sorted((ROOT / directory).rglob("*")):
                if path.is_file():
                    archive.write(path, Path(APP_ID) / path.relative_to(ROOT))
        for filename in APP_FILES:
            archive.write(ROOT / filename, Path(APP_ID) / filename)
    with ZipFile(output) as archive:
        if archive.testzip() is not None:
            raise SystemExit("ZIP integrity check failed")
    print(output)


if __name__ == "__main__":
    main()
