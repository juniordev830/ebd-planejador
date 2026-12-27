"""Exercise the source-only CLI in an independent extraction."""
from hashlib import sha256
import json
from pathlib import Path
from subprocess import run, check_output
import sys
from tempfile import TemporaryDirectory
from zipfile import ZipFile
from package_source import FILES, build

with TemporaryDirectory() as directory:
    root = Path(directory)
    a, b = root / "a.zip", root / "b.zip"
    build(a)
    build(b)
    data = a.read_bytes()
    assert data == b.read_bytes()
    source = root / "source"
    with ZipFile(a) as archive:
        assert archive.testzip() is None
        assert archive.namelist() == sorted(FILES)
        archive.extractall(source)
    run([sys.executable, "tools/test_package.py"], cwd=source, check=True)
    for args in (["main.php", "--self-test"], ["tests/test_planner.php"],
                 ["tests/test_insights.php"], ["tests/test_bible_data.php"]):
        run(["php", *args], cwd=source, check=True)
    fixture = source / "examples/aula-completa.json"
    original = fixture.read_bytes()
    report = json.loads(check_output(["php", "planner.php", str(fixture)], cwd=source))
    assert report["resumo"]["minutos_planejados"] == 90
    assert fixture.read_bytes() == original
    print(f"Source ZIP: {len(data)} bytes SHA-256 {sha256(data).hexdigest()}")
