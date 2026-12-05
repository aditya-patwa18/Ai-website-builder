# AI Website Builder - Setup Details

This file contains setup details for running the project locally. 

## Required Software

- PHP 8.2 or newer
- Composer
- Node.js 20 or newer
- npm
- MySQL 8 or newer

## Database Setup

Create the MySQL database:

```sql
CREATE DATABASE ai_website_builder CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Use these database values in `laravel/.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ai_website_builder
DB_USERNAME=root
DB_PASSWORD=YOUR_MYSQL_PASSWORD
```

## Laravel Environment

Add these values to `laravel/.env`:

```env
APP_NAME="AI Builds My Website"
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

AI_PROVIDER=gemini
GEMINI_API_KEY=YOUR_GEMINI_API_KEY
GEMINI_MODEL=gemini-2.5-flash

OPENROUTER_API_KEY=YOUR_OPENROUTER_API_KEY_OR_LEAVE_EMPTY
OPENROUTER_MODEL=openrouter/free
AI_MAX_CONCURRENCY=4

GOOGLE_SEARCH_API_KEY=YOUR_GOOGLE_SEARCH_API_KEY_OR_LEAVE_EMPTY
GOOGLE_SEARCH_CX=YOUR_GOOGLE_CUSTOM_SEARCH_CX_OR_LEAVE_EMPTY

JWT_SECRET=YOUR_RANDOM_JWT_SECRET
```

Notes:

- `GEMINI_API_KEY` is the primary AI key.
- `OPENROUTER_API_KEY` is optional and is used as a fallback.
- `GOOGLE_SEARCH_API_KEY` and `GOOGLE_SEARCH_CX` are optional. If both are empty, the application uses DuckDuckGo search.
- `JWT_SECRET` should be a long random value.
- `APP_KEY` should be generated locally with the Laravel command below.
- Do not place actual keys directly in source code or commit them to GitHub.

Generate a JWT secret in PowerShell:

```powershell
php -r "echo bin2hex(random_bytes(32));"
```

## First-Time Setup

Run these commands from the project root in PowerShell:

```powershell
cd laravel
Copy-Item .env.example .env
```

Update `laravel/.env` with the database credentials and API keys, then continue:

```powershell
php artisan key:generate
composer install
php artisan storage:link
php artisan migrate
```

Install and run the React frontend:

```powershell
cd ..
cd client
npm install
npm run dev
```

Start Laravel in a second terminal:

```powershell
cd "C:\Users\Aditya Patwa\OneDrive\projects\ai website builder\laravel"
php artisan serve
```

Open the Vite URL printed in the frontend terminal, normally:

```text
http://localhost:5173
```

Laravel runs at:

```text
http://127.0.0.1:8000
```

## Production or Shared Build

To build the React client and copy it into Laravel:

```powershell
cd "C:\Users\Aditya Patwa\OneDrive\projects\ai website builder\client"
npm install
npm run build
Copy-Item -Path "dist\*" -Destination "..\laravel\public\" -Recurse -Force

cd "..\laravel"
php artisan storage:link
php artisan migrate
php artisan serve
```

Then open:

```text
http://127.0.0.1:8000
```
