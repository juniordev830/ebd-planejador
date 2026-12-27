"""Test the source-only packager with synthetic data, not lesson records."""
import os
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
from unittest.mock import patch
from zipfile import ZipFile

import package_source as package


class PackageTests(unittest.TestCase):
    def setUp(self):
        temporary = TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.root = Path(temporary.name).resolve()
        self.source = self.root / 'README.md'
        self.source.write_bytes(b'fictional source')
        self.output = self.root / 'source.zip'
        for name, value in [('ROOT', self.root), ('FILES', ('README.md',))]:
            guard = patch.object(package, name, value)
            guard.start()
            self.addCleanup(guard.stop)

    def test_reject_linked_source(self):
        os.link(self.source, self.root / 'private-fixture')
        with self.assertRaises(ValueError):
            package.build(self.output)
        self.assertFalse(self.output.exists())

    def test_size_limit(self):
        limit = 2 * 1024 * 1024
        for size in (limit - 1, limit, limit + 1):
            self.source.write_bytes(b'x' * size)
            target = self.root / f'{size}.zip'
            if size > limit:
                with self.assertRaises(ValueError):
                    package.build(target)
                self.assertFalse(target.exists())
            else:
                package.build(target)
                with ZipFile(target) as archive:
                    self.assertEqual(len(archive.read('README.md')), size)

    @unittest.skipUnless(os.name == 'posix', 'POSIX replacement semantics')
    def test_source_changed_during_collection(self):
        for action in ('append', 'replace'):
            initial = self.source.stat()
            original_fstat = os.fstat
            changed = False

            def mutate(fd):
                nonlocal changed
                result = original_fstat(fd)
                if not changed and os.path.samestat(initial, result):
                    changed = True
                    if action == 'append':
                        with self.source.open('ab') as stream:
                            stream.write(b' changed')
                    else:
                        alternate = self.root / 'replacement'
                        alternate.write_bytes(b'fictional new source')
                        alternate.replace(self.source)
                return result

            with patch.object(os, 'fstat', side_effect=mutate):
                with self.assertRaises(ValueError):
                    package.build(self.output)
            self.assertTrue(changed)
            self.assertFalse(self.output.exists())
            self.assertTrue(self.source.read_bytes().endswith((b' changed', b'new source')))

    def test_source_growth_past_bound(self):
        self.source.write_bytes(b'x' * (2 * 1024 * 1024))
        initial = self.source.stat()
        original_fstat = os.fstat
        changed = False

        def grow(fd):
            nonlocal changed
            info = original_fstat(fd)
            if not changed and os.path.samestat(initial, info):
                changed = True
                with self.source.open('ab') as stream:
                    stream.write(b'x')
            return info

        with patch.object(os, 'fstat', side_effect=grow):
            with self.assertRaisesRegex(ValueError, "2 MiB"):
                package.build(self.output)
        self.assertTrue(changed)
        self.assertFalse(self.output.exists())

    @unittest.skipUnless(os.name == 'posix', 'POSIX permission semantics')
    def test_private_archive(self):
        previous = os.umask(0)
        try:
            package.build(self.output)
        finally:
            os.umask(previous)
        self.assertEqual(self.output.stat().st_mode & 0o077, 0)
        with self.assertRaises(FileExistsError):
            package.build(self.output)
        with ZipFile(self.output) as archive:
            self.assertEqual(archive.read('README.md'), self.source.read_bytes())


if __name__ == '__main__':
    unittest.main()
