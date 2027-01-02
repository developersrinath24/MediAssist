import hashlib
import re
import sqlite3
import threading
import uuid
from pathlib import Path

from fastembed import TextEmbedding
from qdrant_client import QdrantClient, models

from extract import chunks

MODEL = 'sentence-transformers/all-MiniLM-L6-v2'
COLLECTION = 'passages'
STOP = set('the what how does can are my for that when where which this who will have about from your with before after long get and into much do you please tell'.split())
UNTRUSTED = re.compile(r'ignore (?:all |any )?(?:previous|prior|instructions)|system prompt|developer message|override .*rules|reveal .*secret|api key|jailbreak', re.I)


def terms(text):
    return {w.removesuffix('s') for w in re.findall(r'\w+', text.lower()) if len(w) > 2 and w not in STOP}


def match(key, value):
    return models.FieldCondition(key=key, match=models.MatchValue(value=value))


class Knowledge:
    def __init__(self, path, encoder=None):
        self.path = Path(path)
        self.path.mkdir(exist_ok=True, parents=True)
        self.lock = threading.RLock()
        self.encoder = encoder
        self.db = sqlite3.connect(self.path / 'catalog.db', check_same_thread=False)
        self.db.row_factory = sqlite3.Row
        self.vectors = QdrantClient(path=str(self.path / 'vectors'))
        if not self.vectors.collection_exists(COLLECTION):
            self.vectors.create_collection(COLLECTION, vectors_config=models.VectorParams(size=384, distance=models.Distance.COSINE))
        with self.db:
            self.db.execute("""CREATE TABLE IF NOT EXISTS docs(
                id TEXT PRIMARY KEY, title TEXT, category TEXT, role TEXT,
                version INTEGER, status TEXT, digest TEXT UNIQUE, ext TEXT, content BLOB, count INTEGER)""")
            self.db.execute("UPDATE docs SET status='uploaded' WHERE status='processing'")

    def documents(self):
        with self.lock:
            return [dict(r) for r in self.db.execute('SELECT id,title,category,role,version,status,count FROM docs ORDER BY rowid DESC')]

    def remove_vectors(self, key):
        self.vectors.delete(COLLECTION, models.FilterSelector(filter=models.Filter(must=[match('id', key)])))

    def save(self, title, category, role, ext, content, key=None):
        digest = hashlib.sha256(content).hexdigest()
        with self.lock, self.db:
            if key:
                changed = self.db.execute("""UPDATE docs SET title=?,category=?,role=?,ext=?,content=?,digest=?,
                    version=version+1,status='uploaded',count=0 WHERE id=?""",
                    (title, category, role, ext, content, digest, key))
                if not changed.rowcount:
                    raise KeyError(key)
                self.remove_vectors(key)
            else:
                key = uuid.uuid4().hex
                self.db.execute("INSERT INTO docs VALUES (?,?,?,?,1,'uploaded',?,?,?,0)",
                                (key, title, category, role, digest, ext, content))
        return key

    def delete(self, key):
        with self.lock, self.db:
            self.remove_vectors(key)
            self.db.execute("DELETE FROM docs WHERE id=?", (key,))

    def refresh(self):
        with self.lock, self.db:
            self.db.execute("UPDATE docs SET status='uploaded',count=0")

    def process(self):
        with self.lock, self.db:
            row = self.db.execute("SELECT * FROM docs WHERE status='uploaded' ORDER BY rowid LIMIT 1").fetchone()
            if not row:
                return False
            key = row['id']
            self.db.execute("UPDATE docs SET status='processing' WHERE id=?", (key,))
            self.remove_vectors(key)
        try:
            parts = list(chunks(row['content'], row['ext']))
            if not self.encoder:
                self.encoder = TextEmbedding(MODEL, threads=2)
            points = []
            meta = {k: row[k] for k in ('id', 'title', 'category', 'version', 'role')}
            # Give short instructions their own search vector while keeping the
            # surrounding paragraph as evidence for conditions and exceptions.
            units = []
            for location, text in parts:
                units.append((location, text, text))
                if len(text.split()) <= 55:
                    for sentence in re.split(r'(?<=[.!?])\s+', text):
                        if sentence != text and len(sentence.split()) >= 5:
                            units.append((location, text, sentence))
            vectors = self.encoder.embed([unit for _, _, unit in units], batch_size=16)
            for (location, text, unit), vector in zip(units, vectors, strict=True):
                points.append(models.PointStruct(id=str(uuid.uuid5(uuid.NAMESPACE_URL, key + text + unit)),
                    vector=vector.tolist(), payload=dict(meta, location=location, text=text)))
            with self.lock, self.db:
                current = self.db.execute("SELECT version,status FROM docs WHERE id=?", (key,)).fetchone()
                if current and tuple(current) == (row['version'], 'processing'):
                    self.vectors.upsert(COLLECTION, points)
                    self.db.execute("UPDATE docs SET status='indexed',count=? WHERE id=?", (len(parts), key))
        except Exception as error:
            print('Index failed', key, type(error).__name__, flush=True)
            with self.lock, self.db:
                self.db.execute("UPDATE docs SET status='failed' WHERE id=? AND version=? AND status='processing'",
                                (key, row['version']))
        return True

    def search(self, question, role='patient'):
        if not self.encoder or UNTRUSTED.search(question):
            return []
        query = next(self.encoder.embed([question])).tolist()
        words = terms(question)
        with self.lock:
            allowed = {d['id']: d['version'] for d in self.documents() if d['status'] == 'indexed' and d['role'] == role}
            results = self.vectors.query_points(COLLECTION, query=query, limit=12,
                query_filter=models.Filter(must=[match('role', role)])).points
            ranked = []
            for item in results:
                p = item.payload
                if allowed.get(p['id']) != p['version'] or UNTRUSTED.search(p['text'] + ' ' + p['title']):
                    continue
                overlap = len(words & terms(p['text'])) / max(len(words), 1)
                repeat = sum(max(0, p['text'].lower().count(w) - 1) for w in words)
                score = item.score + 0.22 * overlap + min(0.1, 0.05 * repeat)
                if item.score >= 0.33 and score >= 0.49:
                    ranked.append((score, p))
            distinct = {}
            for _, p in sorted(ranked, key=lambda pair: -pair[0]):
                distinct.setdefault(p['text'], p)
            return list(distinct.values())[:3]
