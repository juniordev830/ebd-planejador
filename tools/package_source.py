"""Build a private deterministic source bundle (no Bible corpus or vendor)."""
from argparse import ArgumentParser
import os
import stat
from pathlib import Path
from zipfile import ZIP_STORED, ZipFile, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
FILES = (
    '.github/workflows/ci.yml',
    '.github/workflows/laravel-api.yml',
    '.gitignore',
    'ARQUITETURA.md',
    'CHANGELOG.md',
    'README.md',
    'VERSION',
    'docs/CRITERIOS_DE_QUALIDADE.md',
    'docs/ENGENHARIA_REVERSA.md',
    'docs/GUIA_DE_VALIDACAO.md',
    'docs/SPEC_CRONOGRAMA_STDIN.md',
    'docs/specs/listas-json-na-aula.md',
    'examples/aula-completa.json',
    'examples/aula.json',
    'examples/serie.json',
    'laravel/.env.example',
    'laravel/.gitignore',
    'laravel/README.md',
    'laravel/app/Http/Controllers/LessonController.php',
    'laravel/artisan',
    'laravel/bootstrap/app.php',
    'laravel/bootstrap/cache/.gitignore',
    'laravel/bootstrap/providers.php',
    'laravel/composer.json',
    'laravel/composer.lock',
    'laravel/config/cache.php',
    'laravel/config/filesystems.php',
    'laravel/public/index.php',
    'laravel/routes/api.php',
    'laravel/storage/framework/cache/data/.gitignore',
    'laravel/storage/framework/sessions/.gitignore',
    'laravel/storage/framework/views/.gitignore',
    'laravel/storage/logs/.gitignore',
    'laravel/tests/regression.php',
    'laravel/tests/smoke.php',
    'main.php',
    'planner.php',
    'scripts/instalar-base-biblica.sh',
    'src/BibleData.php',
    'src/Planner.php',
    'src/SeriesInsights.php',
    'tests/test_bible_data.php',
    'tests/test_insights.php',
    'tests/test_planner.php',
    'tools/benchmark.php',
    'tools/package_source.py',
    'tools/test_package.py',
    'tools/verify_source.py',
)

MAX_SOURCE_BYTES = 2 * 1024 * 1024


def fingerprint(info, *, mixed=False):
    # Some Windows Python versions expose different ctime meanings for
    # path and descriptor APIs. Keep ctime checks within each same API.
    clock = info.st_ctime_ns
    if mixed:
        clock = getattr(info, "st_birthtime_ns", clock if os.name != "nt" else None)
    return (info.st_dev, info.st_ino, info.st_nlink, info.st_size,
            info.st_mtime_ns, clock)


def read_member(path: Path) -> bytes:
    before = path.lstat()
    if (not stat.S_ISREG(before.st_mode) or before.st_nlink != 1
            or path.resolve() != path):
        raise ValueError("source must be a regular unlinked file")
    flags = os.O_RDONLY | getattr(os, "O_BINARY", 0)
    flags |= getattr(os, "O_NOFOLLOW", 0) | getattr(os, "O_NONBLOCK", 0)
    with os.fdopen(os.open(path, flags), "rb") as stream:
        opened = os.fstat(stream.fileno())
        if (not stat.S_ISREG(opened.st_mode)
                or fingerprint(before, mixed=True) != fingerprint(opened, mixed=True)):
            raise ValueError("source changed during collection")
        if opened.st_size > MAX_SOURCE_BYTES:
            raise ValueError("source exceeds 2 MiB")
        data = stream.read(MAX_SOURCE_BYTES + 1)
        if len(data) > MAX_SOURCE_BYTES:
            raise ValueError("source exceeds 2 MiB")
        after = os.fstat(stream.fileno())
        current = path.lstat()
        if (len(data) != opened.st_size or fingerprint(opened) != fingerprint(after)
                or fingerprint(before) != fingerprint(current)
                or fingerprint(after, mixed=True) != fingerprint(current, mixed=True)
                or not stat.S_ISREG(current.st_mode) or path.resolve() != path):
            raise ValueError("source changed during collection")
        return data


def build(output: Path):
    assets = [(name, read_member(ROOT / name)) for name in FILES]
    output.parent.mkdir(parents=True, exist_ok=True)
    # Private from creation on POSIX; preserve exclusive destination behavior.
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL | getattr(os, "O_BINARY", 0)
    with os.fdopen(os.open(output, flags, 0o600), "wb") as stream:
        with ZipFile(stream, "w", compression=ZIP_STORED) as archive:
            for name, data in assets:
                member = ZipInfo(name, (1980, 1, 1, 0, 0, 0))
                member.create_system = 3
                member.external_attr = 0o100644 << 16
                archive.writestr(member, data)

if __name__ == "__main__":
    parser = ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, default=ROOT / "dist/ebd-planejador-0.1.0-source.zip")
    build(parser.parse_args().output)
