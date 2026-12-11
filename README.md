# IskoFinds — PUP Campus Marketplace

**IskoFinds** is a PHP MVC web application built for Polytechnic University of the Philippines (PUP) students to buy, sell, trade, rent, and borrow campus essentials—including textbooks, uniforms, electronics, and school supplies—within a verified `@iskolarngbayan.pup.edu.ph` community.

---

## Features

- **PUP Student Authentication** — Registration restricted to `@iskolarngbayan.pup.edu.ph` emails with Resend email OTP verification, OTP login, password reset, "Remember Me" tokens, and optional Microsoft OAuth 2.0 (Entra ID) sign-in.
- **Marketplace Listings** — Post items for **Selling**, **Trading**, **Renting**, or **Borrowing** with up to 5 photos (JPG, PNG, or WEBP, auto-compressed to WebP when GD is enabled). Includes search, category/condition/transaction filtering, sorting, pagination, threaded comments with image attachments, seller profiles, and seller ratings.
- **Transactions & Digital Receipts** — Tracks offline campus meetup agreements (buyer request → seller accept/decline → dual completion confirmation) and generates printable digital receipts.
- **Community Forum** — Campus "Looking For" / request board with categories, budgets, open/fulfilled/closed statuses, and replies with optional listing attachments and offers.
- **Real-Time Chat & Safety** — Direct buyer–seller messaging powered by the Nexconn SDK, navbar unread message notifications, user blocking, and automatic keyword/profanity/scam flagging.
- **Moderation & Admin Control Panel** — Listing and forum post approval queues, user/listing reports, auto-flagged chat review, account warnings and suspensions, in-app notifications, and a dedicated Admin Control Panel (`/admin`).

---

## Tech Stack

| Layer | Technology |
| --- | --- |
| **Backend** | PHP 8.1+ (custom MVC router, PDO prepared statements; no Composer required) |
| **Database** | Supabase PostgreSQL (recommended, full 3NF schema) or MySQL / MariaDB (XAMPP) |
| **File Storage** | Supabase Storage (cloud/Vercel) with automatic local `public/uploads/` fallback |
| **Frontend** | HTML, CSS, Vanilla JS + `esbuild` bundles (`@nexconn/chat`, `@nexconn/chatui`, `@nexconn/engine`, `lit`) |
| **Email & Auth** | Resend API (OTP & contact notifications), Microsoft Entra ID (optional OAuth) |
| **Deployment** | Local Apache (XAMPP) or Vercel (`vercel-php@0.7.3`) |

---

## Prerequisites

- **PHP 8.1+** (e.g., via [XAMPP](https://www.apachefriends.org/)) with Apache `mod_rewrite` enabled and the following PHP extensions enabled in `php.ini`:
  - `pdo_pgsql` and `pgsql` (required for Supabase PostgreSQL)
  - `pdo_mysql` (required if using local MySQL)
  - `curl`, `fileinfo`, and `gd` (recommended for WebP image compression)
- **Database**: A [Supabase](https://supabase.com/) PostgreSQL project (recommended) or local MySQL via XAMPP/phpMyAdmin.
- **Node.js 18+ & npm**: Only needed if you modify and rebuild the Nexconn chat JavaScript bundles (pre-built bundles are already committed under `public/assets/js/`).
- **Third-Party Accounts** (as needed for full functionality):
  - [Resend](https://resend.com/) API key for registration/login/reset OTP emails
  - [Nexconn](https://console.nexconn.io/) App Key & App Secret for real-time chat
  - Microsoft Entra ID app registration (optional, for Microsoft OAuth)

---

## Project Structure

```text
IskoFinds/
├── api/
│   └── index.php                 # Vercel serverless entry point
├── config/
│   ├── app.php                   # Path constants, autoloader, baseUrl(), session bootstrap
│   ├── database.php              # Legacy/adapter PDO entry point
│   ├── database_adapter.php      # Cross-driver (MySQL/PostgreSQL) query adapter
│   ├── datetime.php              # Timezone helpers (defaults to Asia/Manila)
│   ├── env.php                   # Lightweight .env loader
│   ├── microsoft_oauth.php       # Optional Microsoft OAuth 2.0 config
│   └── resend.php                # Resend email API config
├── database/
│   ├── supabase_setup.sql        # Full 3NF PostgreSQL schema (recommended for fresh setup)
│   ├── mysql_setup.sql           # Local MySQL setup script
│   └── migrations/               # Incremental SQL migrations for existing databases
├── public/
│   ├── index.php                 # Front controller & route definitions
│   ├── .htaccess                 # URL rewriting
│   ├── actions/                  # Form handlers (login, register, OAuth, profile, contact)
│   ├── api/                      # JSON API endpoints (products, forum, chat, admin, OTPs, etc.)
│   ├── assets/
│   │   ├── css/custom.css
│   │   └── js/                   # Frontend scripts & pre-built Nexconn bundles
│   ├── images/                   # Static UI & sample product images
│   └── uploads/                  # Local fallback storage (avatars/, products/)
├── src/
│   ├── Controllers/              # MVC page controllers
│   ├── Core/                     # Router, Database, DatabaseSessionHandler, Session, Model, Controller
│   ├── Middleware/               # Auth middleware
│   ├── Models/                   # User, Product, ContactInquiry, AdminModel
│   ├── Services/                 # StorageService, NexconnService, ResendService, ChatSafetyService, ModerationService, NotificationService
│   └── js/                       # Source files for Nexconn chat & notifier bundles
├── views/
│   ├── admin/                    # Admin Control Panel & admin login views
│   ├── auth/                     # Login, register, forgot password views
│   ├── errors/                   # 404 error page
│   ├── layouts/                  # Shared header & footer
│   ├── pages/                    # Home, listings, forum, chats, transactions, moderation, profile, etc.
│   └── partials/                 # Modals (post item, product detail, forum post, report)
├── .env.example                  # Environment variable template
├── .htaccess                     # Blocks private dirs and routes traffic to public/
├── package.json                  # Nexconn SDK dependencies & esbuild scripts
└── vercel.json                   # Vercel routing & PHP runtime configuration
```

---

## Local Setup (XAMPP)

### 1. Clone the Repository

Clone into your XAMPP `htdocs` directory:

```bash
cd C:\xampp\htdocs
git clone https://github.com/RorentsuoG06/IskoFinds.git PUPMarket
cd PUPMarket
```

> You can name the folder `IskoFinds` or `PUPMarket`; `baseUrl()` automatically detects the folder name.

### 2. Enable Required PHP Extensions

Open `C:\xampp\php\php.ini` and ensure these extensions are uncommented (remove the leading `;`):

```ini
extension=curl
extension=fileinfo
extension=gd
extension=pdo_mysql
extension=pdo_pgsql
extension=pgsql
```

Restart **Apache** from the XAMPP Control Panel after saving `php.ini`.

### 3. Configure Environment Variables

Copy `.env.example` to `.env` in the project root:

```powershell
Copy-Item .env.example .env
```

Edit `.env` with your credentials. **Never commit `.env` to version control.**

#### Environment Variable Reference

| Variable | Required | Default | Description |
| --- | --- | --- | --- |
| `DB_CONNECTION` | Yes | `mysql` | Database driver: `pgsql` (Supabase, recommended) or `mysql` (XAMPP) |
| `SUPABASE_DB_HOST` | If `pgsql` | — | Supabase Postgres host (e.g., `aws-0-ap-southeast-1.pooler.supabase.com`) |
| `SUPABASE_DB_PORT` | If `pgsql` | `5432` | Supabase Postgres port (`5432` or `6543` for transaction pooler) |
| `SUPABASE_DB_NAME` | If `pgsql` | `postgres` | Supabase database name |
| `SUPABASE_DB_USER` | If `pgsql` | `postgres` | Supabase database user (e.g., `postgres.<project_ref>` for pooler) |
| `SUPABASE_DB_PASSWORD` | If `pgsql` | — | Supabase database password |
| `SUPABASE_DB_SSLMODE` | If `pgsql` | `require` | PostgreSQL SSL mode |
| `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASS` | If `mysql` | `localhost` / `3306` / `db_pupmarket` / `root` / *(empty)* | Local MySQL connection settings |
| `SUPABASE_URL` | For cloud uploads | — | Project URL (`https://<project_ref>.supabase.co`). If omitted locally, uploads fall back to `public/uploads/` |
| `SUPABASE_SERVICE_ROLE_KEY` | For cloud uploads | — | Supabase `service_role` or `sb_secret_` key (also accepts `SUPABASE_SECRET_KEY`) |
| `SUPABASE_STORAGE_BUCKET` | For cloud uploads | `pupmarket-uploads` | Public Supabase Storage bucket name |
| `RESEND_API_KEY` | For OTP emails | — | Resend API key for registration, login, and password reset OTPs |
| `RESEND_FROM_EMAIL` | For OTP emails | `IskoFinds <onboarding@resend.dev>` | Verified sender address in Resend |
| `CONTACT_NOTIFY_EMAIL` | Optional | — | Email address that receives contact form notifications |
| `NEXCONN_APP_KEY` | For chat | — | Nexconn application key |
| `NEXCONN_APP_SECRET` | For chat | — | Nexconn application secret (server-side only; never expose to JS) |
| `NEXCONN_REGION` | For chat | `SG` | Nexconn data-center region (`SG`, `NA`, or `SA`) |
| `MICROSOFT_CLIENT_ID` | Optional | — | Microsoft Entra ID OAuth client ID |
| `MICROSOFT_CLIENT_SECRET` | Optional | — | Microsoft Entra ID OAuth client secret |
| `MICROSOFT_TENANT` | Optional | `common` | Entra ID tenant ID or `common` |
| `MICROSOFT_REDIRECT_URI` | Optional | Auto-detected | Explicit OAuth callback URL (`.../actions/microsoft_callback.php`) |
| `APP_TIMEZONE` | Optional | `Asia/Manila` | Application display timezone |
| `SESSION_DRIVER` | Optional | File (`database` on Vercel) | Set to `database` to store PHP sessions in the `php_sessions` table |

### 4. Set Up the Database

#### Option A: Supabase PostgreSQL (Recommended)

1. Open your project's **SQL Editor** in the Supabase Dashboard.
2. For a **fresh database**, copy and run [`database/supabase_setup.sql`](database/supabase_setup.sql).
   - This creates all 3NF tables, indexes, triggers, lookup values (`listing_categories`, `listing_conditions`, `transaction_types`), seeded `moderation_keywords`, forum tables, notifications, approvals, moderation enforcement columns, and `php_sessions`.
3. If you are **upgrading an existing Supabase database**, run only the newer `*_supabase.sql` files in [`database/migrations/`](database/migrations/) in chronological order.
4. Set `DB_CONNECTION=pgsql` and your `SUPABASE_DB_*` credentials in `.env`.

#### Option B: Local MySQL (XAMPP)

> **Note:** The latest schema additions (forums, notifications, listing/forum approval queues, moderation enforcement, and 3NF normalization) were built for Supabase PostgreSQL. Use Option A for full feature parity.

1. Start **MySQL** in XAMPP Control Panel and open phpMyAdmin at `http://localhost/phpmyadmin/`.
2. Open the **SQL** tab and run [`database/mysql_setup.sql`](database/mysql_setup.sql) (creates `db_pupmarket` and core tables).
3. If upgrading an older local MySQL database, run the matching MySQL migration scripts in [`database/migrations/`](database/migrations/).
4. Keep `DB_CONNECTION=mysql` in `.env`.

### 5. Set Up Uploads Storage

- **Local fallback**: Make sure Apache has write access to `public/uploads/products/` and `public/uploads/avatars/`.
- **Supabase Storage** (recommended if mirroring production): Create a **public** bucket named `pupmarket-uploads` in Supabase Storage and set `SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY`, and `SUPABASE_STORAGE_BUCKET` in `.env`.

### 6. (Optional) Rebuild the Chat JavaScript Bundles

Pre-built bundles already exist at `public/assets/js/nexconn-chat.bundle.js` and `public/assets/js/nav-chat-notifier.bundle.js`. You only need Node.js if you edit `src/js/nexconn-chat.js` or `src/js/nav-chat-notifier.js`:

```bash
npm install
npm run build:chat
npm run build:notifier
```

### 7. Run the Application

1. Start **Apache** (and **MySQL** if using Option B) in the XAMPP Control Panel.
2. Open your browser and visit:
   ```text
   http://localhost/PUPMarket/
   ```
   *(Replace `PUPMarket` with your folder name if different. Always access via `http://localhost/...`, never by double-clicking PHP files.)*

---

## Creating an Admin / Moderator Account

1. Register a regular student account through `/register`.
2. Promote that account in your database SQL editor:

   **Supabase / PostgreSQL:**
   ```sql
   UPDATE users SET is_admin = TRUE WHERE username = 'your_admin_username';
   ```

   **MySQL:**
   ```sql
   UPDATE users SET is_admin = 1 WHERE username = 'your_admin_username';
   ```

3. Sign in to the Admin Control Panel at `/admin-login` (or visit `/admin` and `/moderation` while signed in).

---

## Deploying to Vercel

1. **Database**: Run [`database/supabase_setup.sql`](database/supabase_setup.sql) in the Supabase SQL Editor (includes the `php_sessions` table required for serverless PHP sessions).
2. **Storage**: In Supabase Storage, create a **public** bucket named `pupmarket-uploads`.
3. **Environment Variables**: In **Vercel Project Settings → Environment Variables**, configure:
   - `DB_CONNECTION=pgsql`
   - `SUPABASE_DB_HOST`, `SUPABASE_DB_PORT`, `SUPABASE_DB_NAME`, `SUPABASE_DB_USER`, `SUPABASE_DB_PASSWORD`, `SUPABASE_DB_SSLMODE=require`
   - `SUPABASE_URL`, `SUPABASE_SERVICE_ROLE_KEY`, `SUPABASE_STORAGE_BUCKET=pupmarket-uploads`
   - `NEXCONN_APP_KEY`, `NEXCONN_APP_SECRET`, `NEXCONN_REGION`
   - `RESEND_API_KEY`, `RESEND_FROM_EMAIL`
   - *(Optional)* `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`, `MICROSOFT_TENANT`, `MICROSOFT_REDIRECT_URI`, `CONTACT_NOTIFY_EMAIL`
4. **Deploy**: Import the GitHub repository into Vercel and deploy.
   - `vercel.json` routes requests to `api/index.php` using `vercel-php@0.7.3` and blocks direct access to private directories.
   - `DatabaseSessionHandler` automatically activates on Vercel to persist PHP sessions in `php_sessions`.
   - `StorageService` automatically uploads compressed WebP images to Supabase Storage.

---

## Security Notes

- Never commit `.env` or place server secrets (`NEXCONN_APP_SECRET`, `SUPABASE_SERVICE_ROLE_KEY`, `RESEND_API_KEY`, `MICROSOFT_CLIENT_SECRET`, database passwords) in frontend JavaScript.
- Both `.htaccess` (Apache) and `vercel.json` (Vercel) deny public HTTP access to `.env`, `config/`, `src/`, `views/`, and `database/`.
- All database queries use PDO prepared statements, and state-changing actions are protected with CSRF tokens.
