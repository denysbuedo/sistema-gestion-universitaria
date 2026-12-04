#!/usr/bin/env python3
"""Empaqueta únicamente archivos versionados de un commit, sin depender del checkout."""
import argparse
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import subprocess
import tarfile


def package(ref, output):
    commit = subprocess.check_output(['git', 'rev-parse', '--verify', ref + '^{commit}'], text=True).strip()
    # En Windows, core.autocrlf puede convertir los scripts del archivo a CRLF.
    source = subprocess.check_output(['git', '-c', 'core.autocrlf=false', '-c', 'core.eol=lf', 'archive', '--format=tar', commit])
    files = {}
    excluded = {'.env', '.env.local', '.env.local.php', 'acceso.txt', 'acceso.md', 'aceeso_fuc.txt', 'codex.txt'}
    with tarfile.open(fileobj=io.BytesIO(source)) as archive:
        for member in archive.getmembers():
            if member.isdir():
                continue
            name = member.name
            if name == 'config/jwt/.gitignore':
                continue
            parts = PurePosixPath(name).parts
            if not member.isfile() or '..' in parts or name.startswith('/'):
                raise ValueError('Solo se permiten rutas relativas y archivos regulares: ' + name)
            if (name.lower() in excluded or name.startswith(('.git/', '.codex/', 'vendor/', 'var/', 'public/uploads/', 'config/jwt/'))
                    or name.endswith('.local') or name.endswith(('.dump', '.backup', '.pem'))):
                raise ValueError('Archivo protegido versionado; cancelar publicación: ' + name)
            files[name] = archive.extractfile(member).read()
    metadata = {'commit': commit, 'files': {name: hashlib.sha256(data).hexdigest() for name, data in files.items()}}
    files['RELEASE.json'] = json.dumps(metadata, sort_keys=True).encode()
    output = Path(output)
    output.parent.mkdir(parents=True, exist_ok=True)
    with tarfile.open(output, 'w:gz') as archive:
        for name, data in sorted(files.items()):
            info = tarfile.TarInfo(name)
            info.size = len(data)
            info.mode = 0o644
            archive.addfile(info, io.BytesIO(data))
    digest = hashlib.sha256(output.read_bytes()).hexdigest()
    output.with_suffix(output.suffix + '.sha256').write_text(digest + '  ' + output.name + '\n')
    return {'commit': commit, 'sha256': digest, 'artifact': str(output), 'files': len(files) - 1}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--ref', required=True)
    parser.add_argument('--output', required=True)
    args = parser.parse_args()
    print(json.dumps(package(args.ref, args.output)))
