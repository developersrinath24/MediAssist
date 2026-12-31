MediAssist
MediAssist is a healthcare consultation platform for a senior PHP developer assessment. This initial setup runs the CodeIgniter 4 starter with PHP 8.4 and Composer in Docker. MySQL, authentication, bookings, sandbox payments, AI assistants, MCP, RAG, and CI are planned.
Local setup
Install Git and Docker Desktop. On Windows, use Docker Desktop's WSL 2 engine. Start Docker Desktop, clone this repository, and run these commands from the repository root:
docker compose build
docker compose run --rm app composer install --working-dir=backend
if (-not (Test-Path backend/.env)) { Copy-Item backend/env backend/.env }
docker compose up -d
Open http://localhost:8080 and confirm the CodeIgniter welcome page loads.
Useful commands
docker compose ps
docker compose logs app
docker compose down
Project layout
Path	Purpose
backend/	CodeIgniter application
backend/public/	Public web root
Dockerfile	PHP and Composer image
compose.yaml	Local app service and port mapping
Commit backend/composer.lock so reviewers can install the same dependencies. Keep backend/.env, secrets, and backend/vendor/ out of Git.