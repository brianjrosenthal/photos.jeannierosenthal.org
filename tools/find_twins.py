#!/usr/bin/env python3
"""Find near-duplicate photos: other shots of the same moment, and edited or saved copies.

They label candidates in the admin ("Near-duplicate of #4") and are the "3 similar photos" on the
public site. Run after importing new media. On the Mac that has the judy_photos project beside this one
(its picture-recognition model is used; everything runs locally):

    ssh root@SERVER 'mariadb photosjeannie -Ne "select photos_uuid,year,kind,taken_at,coalesce(folder,year) from media"' > cache/items.tsv
    ../judy_photos/.venv/bin/python tools/find_twins.py cache/items.tsv <media base URL> > cache/twins.sql
    ssh root@SERVER 'mariadb photosjeannie' < cache/twins.sql

Two items of the same kind and year are twins when their picture vectors are
  - at least 0.88 alike and taken within five minutes of each other (another shot of the same moment), or
  - at least 0.95 alike, whenever they were taken (a saved copy or an edited version).
Thumbnails and vectors are kept in cache/, so a later run only does what is new.
"""
import sys
import time
import urllib.error
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime
from pathlib import Path

import numpy as np
from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
JUDY = ROOT.parent / "judy_photos"
sys.path.insert(0, str(JUDY / "tools"))
from embed import MEAN, STD, session  # noqa: E402

SAME_MOMENT, MINUTES, SAME_PICTURE = 0.88, 5, 0.95
THUMBS, VECTORS = ROOT / "cache/thumbs", ROOT / "cache/vectors.npz"


def thumbnail(base: str, uuid: str, folder: str) -> Path:
    """The item's thumbnail on this Mac, downloaded once (the public storage address limits how fast)."""
    path = THUMBS / f"{uuid}.jpg"
    for attempt in range(8):
        if path.exists():
            return path
        try:
            request = urllib.request.Request(f"{base}/{folder}/thumb/{uuid}.jpg", headers={"User-Agent": "Mozilla/5.0"})
            data = urllib.request.urlopen(request, timeout=30).read()
            part = path.with_suffix(".part")
            part.write_bytes(data)
            part.rename(path)
        except urllib.error.HTTPError as error:
            if error.code != 429:
                raise RuntimeError(f"{folder}/{uuid}: HTTP {error.code}") from error
            time.sleep(2 + 2 * attempt)
        except OSError:
            time.sleep(1 + attempt)
    if path.exists():
        return path
    raise RuntimeError(f"{folder}/{uuid}: could not download the thumbnail")


def model_input(path: Path) -> np.ndarray:
    small = Image.open(path).convert("RGB").resize((224, 224), Image.BICUBIC)
    return ((np.asarray(small, "f4") / 255 - MEAN) / STD).transpose(2, 0, 1)


def main() -> None:
    items = [line.split("\t") for line in Path(sys.argv[1]).read_text().splitlines()]
    THUMBS.mkdir(parents=True, exist_ok=True)
    with ThreadPoolExecutor(24) as pool:
        paths = dict(zip([i[0] for i in items], pool.map(lambda i: thumbnail(sys.argv[2].rstrip("/"), i[0], i[4]), items)))
    print(f"{len(paths)} thumbnails", file=sys.stderr)

    vectors = {}
    if VECTORS.exists():
        saved = np.load(VECTORS)
        vectors = dict(zip(saved["u"].tolist(), saved["e"]))
    todo = [u for u in paths if u not in vectors]
    model = session("vision", 8) if todo else None
    with ThreadPoolExecutor(4) as pool:
        for start in range(0, len(todo), 32):
            batch = todo[start:start + 32]
            found = model.run(["image_embeds"], {"pixel_values": np.stack(list(pool.map(model_input, [paths[u] for u in batch])))})[0]
            vectors.update(zip(batch, found / np.linalg.norm(found, axis=1, keepdims=True)))
    np.savez(VECTORS, u=np.array(list(vectors)), e=np.stack(list(vectors.values())).astype("f4"))

    pairs = []
    for year in sorted({i[1] for i in items}):
        group = [i for i in items if i[1] == year]
        at = np.array([datetime.fromisoformat(i[3]).timestamp() for i in group])
        kind = np.array([i[2] for i in group])
        v = np.stack([vectors[i[0]] for i in group])
        alike = v @ v.T
        close = np.abs(at[:, None] - at[None]) <= MINUTES * 60
        twins = (((alike >= SAME_MOMENT) & close) | (alike >= SAME_PICTURE)) & (kind[:, None] == kind[None])
        np.fill_diagonal(twins, False)
        pairs += [(group[a][0], group[b][0]) for a, b in np.argwhere(twins)]
    print("START TRANSACTION;\nCREATE TEMPORARY TABLE t (a VARCHAR(64), b VARCHAR(64)) DEFAULT CHARSET=utf8mb4;")
    for start in range(0, len(pairs), 1000):
        print("INSERT INTO t VALUES " + ",".join(f"('{a}','{b}')" for a, b in pairs[start:start + 1000]) + ";")
    print("DELETE FROM media_twins;")
    print("INSERT INTO media_twins (media_id, twin_id) SELECT a.id, b.id FROM t JOIN media a ON a.photos_uuid = t.a JOIN media b ON b.photos_uuid = t.b;\nCOMMIT;")
    print(f"{len(items)} items, {len(pairs) // 2} pairs of twins", file=sys.stderr)


if __name__ == "__main__":
    main()
