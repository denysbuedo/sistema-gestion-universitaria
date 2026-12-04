#!/usr/bin/env python3
"""Verifica el manifiesto y extrae un paquete SGU en un directorio vacío."""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import tarfile


def verify(artifact, digest, commit, destination):
    if not re.fullmatch(r'[0-9a-f]{64}', digest) or not re.fullmatch(r'[0-9a-f]{40}', commit):
        raise ValueError('Hash o commit no válido')
    if hashlib.sha256(Path(artifact).read_bytes()).hexdigest() != digest:
        raise ValueError('El hash del paquete no coincide')
    destination = Path(destination)
    if not destination.is_dir() or any(destination.iterdir()):
        raise ValueError('El destino debe ser un directorio vacío')
    with tarfile.open(artifact, 'r:gz') as archive:
        members = archive.getmembers()
        names = [m.name for m in members]
        if len(set(names)) != len(names):
            raise ValueError('Rutas duplicadas')
        for m in members:
            path = PurePosixPath(m.name)
            if not m.isfile() or path.is_absolute() or '..' in path.parts or '\\' in m.name or path.as_posix() != m.name or ':' in path.parts[0]:
                raise ValueError('Ruta o tipo de archivo no permitido')
            if m.name.lower() in {'.env', '.env.local', '.env.local.php', 'acceso.md', 'acceso.txt', 'aceeso_fuc.txt'} or m.name.startswith(('vendor/', 'var/', 'public/uploads/', '.git/', '.codex/', 'config/jwt/')) or m.name.endswith(('.pem', '.local')):
                raise ValueError('Archivo protegido en el paquete')
        meta = json.load(archive.extractfile('RELEASE.json'))
        if meta['commit'] != commit or set(meta['files']) != set(names) - {'RELEASE.json'}:
            raise ValueError('Manifiesto o commit incorrecto')
        for name, expected in meta['files'].items():
            if hashlib.sha256(archive.extractfile(name).read()).hexdigest() != expected:
                raise ValueError('Contenido diferente del manifiesto: ' + name)
        for member in members:
            target = destination / member.name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(archive.extractfile(member).read())
            target.chmod(0o644)
    return meta


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('artifact')
    p.add_argument('sha256')
    p.add_argument('commit')
    p.add_argument('destination')
    a = p.parse_args()
    metadata = verify(a.artifact, a.sha256, a.commit, a.destination)
    print('Commit y ' + str(len(metadata['files'])) + ' archivos verificados')
