import base64
import sqlite3
import threading
from contextlib import asynccontextmanager
from pathlib import Path
from typing import Literal

from fastapi import FastAPI, HTTPException
from pydantic import BaseModel, Field

from knowledge import Knowledge, MODEL, TextEmbedding

store = Knowledge('/data')
stop = threading.Event()


def worker():
    while not stop.is_set():
        try:
            if not store.encoder:
                store.encoder = TextEmbedding(MODEL, threads=2)
            if not store.process():
                stop.wait(1)
        except Exception as error:
            print('Worker unavailable', type(error).__name__, flush=True)
            stop.wait(10)


@asynccontextmanager
async def lifespan(app):
    marker = Path('/data/seeded')
    if not marker.exists():
        if not store.documents():
            store.save('MediAssist patient guide', 'Policies', 'patient', 'md', Path('policies.md').read_bytes())
        marker.touch()
    thread = threading.Thread(target=worker, daemon=True)
    thread.start()
    yield
    stop.set()
    thread.join(3)


app = FastAPI(lifespan=lifespan, docs_url=None, redoc_url=None)


class Document(BaseModel):
    title: str = Field(min_length=1, max_length=100)
    category: str = Field(min_length=1, max_length=50)
    role: Literal['patient', 'staff']
    ext: Literal['md', 'txt', 'pdf', 'docx']
    data: str = Field(max_length=2800000)
    key: str | None = Field(default=None, pattern='^[a-f0-9]{32}$')


class Question(BaseModel):
    query: str = Field(min_length=1, max_length=2000)


@app.get('/documents')
def documents():
    return store.documents()


@app.post('/documents')
def save(doc: Document):
    try:
        data = base64.b64decode(doc.data, validate=True)
        if not 0 < len(data) <= 2097152:
            raise ValueError()
        return {'id': store.save(doc.title, doc.category, doc.role, doc.ext, data, doc.key)}
    except sqlite3.IntegrityError:
        raise HTTPException(409, 'Duplicate content')
    except (ValueError, KeyError):
        raise HTTPException(400, 'Invalid document')


@app.delete('/documents/{key}')
def delete(key: str):
    store.delete(key)
    return {}


@app.post('/refresh')
def refresh():
    store.refresh()
    return {}


@app.post('/search')
def search(body: Question):
    if not store.encoder:
        raise HTTPException(503, 'Model loading')
    return store.search(body.query)
