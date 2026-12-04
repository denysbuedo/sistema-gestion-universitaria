import hashlib
import importlib.util
import io
import json
from pathlib import Path
import tarfile
import tempfile
import unittest

spec = importlib.util.spec_from_file_location('verify_release', Path(__file__).parents[1] / 'verify-release.py')
verifier = importlib.util.module_from_spec(spec)
spec.loader.exec_module(verifier)


class ReleaseTest(unittest.TestCase):
    def archive(self, folder, files, expected=None):
        commit = 'a' * 40
        hashes = {name: hashlib.sha256(data).hexdigest() for name, data in files.items()}
        metadata = json.dumps({'commit': commit, 'files': expected or hashes}).encode()
        package = folder / 'release.tar.gz'
        with tarfile.open(package, 'w:gz') as archive:
            for name, data in dict(files, **{'RELEASE.json': metadata}).items():
                member = tarfile.TarInfo(name)
                member.size = len(data)
                archive.addfile(member, io.BytesIO(data))
        return package, hashlib.sha256(package.read_bytes()).hexdigest(), commit

    def check(self, files, mutate_hash=False, expected=None):
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            package, digest, commit = self.archive(folder, files, expected)
            dest = folder / 'target'
            dest.mkdir()
            return verifier.verify(package, '0' * 64 if mutate_hash else digest, commit, dest)

    def test_valid_package(self):
        self.assertEqual('a' * 40, self.check({'public/index.php': b'<?php'})['commit'])

    def test_rejects_changed_artifact(self):
        with self.assertRaises(ValueError):
            self.check({'index.php': b'code'}, mutate_hash=True)

    def test_rejects_changed_file(self):
        with self.assertRaises(ValueError):
            self.check({'index.php': b'code'}, expected={'index.php': '0' * 64})

    def test_rejects_traversal(self):
        with self.assertRaises(ValueError):
            self.check({'../outside.php': b'code'})

    def test_rejects_noncanonical_and_drive_paths(self):
        for path in ['./.env.local', 'C:/outside.php', 'public\\index.php']:
            with self.subTest(path=path), self.assertRaises(ValueError):
                self.check({path: b'code'})

    def test_rejects_secrets_and_runtime_paths(self):
        for path in ['.env.local', 'acceso.md', 'config/jwt/private.pem', 'public/uploads/doc.pdf', 'vendor/file.php']:
            with self.subTest(path=path), self.assertRaises(ValueError):
                self.check({path: b'sensitive'})

    def test_rejects_symbolic_links(self):
        with tempfile.TemporaryDirectory() as temp:
            folder = Path(temp)
            package = folder / 'bad.tar.gz'
            with tarfile.open(package, 'w:gz') as archive:
                link = tarfile.TarInfo('link')
                link.type = tarfile.SYMTYPE
                link.linkname = '/etc/passwd'
                archive.addfile(link)
            dest = folder / 'dest'
            dest.mkdir()
            with self.assertRaises(ValueError):
                verifier.verify(package, hashlib.sha256(package.read_bytes()).hexdigest(), 'a' * 40, dest)


if __name__ == '__main__':
    unittest.main()
