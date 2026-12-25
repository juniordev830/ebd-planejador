"""Build a private deterministic source bundle (no Bible corpus or vendor)."""
from argparse import ArgumentParser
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
    'tools/verify_source.py',
)

def build(output: Path):
    assets = []
    for name in FILES:
        path = ROOT / name
        if not path.is_file() or path.resolve() != path:
            raise ValueError(f"expected regular source file: {name}")
        assets.append((name, path.read_bytes()))
    output.parent.mkdir(parents=True, exist_ok=True)
    with ZipFile(output, "x", compression=ZIP_STORED) as archive:
        for name, data in assets:
            member = ZipInfo(name, (1980, 1, 1, 0, 0, 0))
            member.create_system = 3
            member.external_attr = 0o100644 << 16
            archive.writestr(member, data)

if __name__ == "__main__":
    parser = ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, default=ROOT / "dist/ebd-planejador-0.1.0-source.zip")
    build(parser.parse_args().output)
