FROM python:3.12-slim
WORKDIR /srv
RUN pip install --no-cache-dir mcp==1.26.0
COPY *.py .
COPY faq.txt .
USER nobody
CMD ["python", "server.py"]
