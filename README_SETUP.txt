ISKOFINDS PHP + MYSQL / SUPABASE SETUP
============================

This version converts the IskoFinds pages into PHP pages and includes a
responsive visual design and modular product JavaScript features.

REQUIREMENTS
------------
1. XAMPP (Apache + MySQL + PHP with pdo_mysql / pdo_pgsql)
2. phpMyAdmin (for local MySQL) or Supabase (for PostgreSQL)
3. Node.js + npm (only if rebuilding the Nexconn chat JS bundle)

PROJECT STRUCTURE
-----------------
IskoFinds/
│
├── .env.example
├── .htaccess
├── database.sql
├── package.json
├── README.md
├── README_SETUP.txt
│
├── config/
│   ├── app.php
│   ├── database.php
│   ├── database_adapter.php
│   ├── env.php
│   ├── environment.php
│   ├── microsoft_oauth.php
│   └── resend.php
│
├── database/
│   ├── mysql_setup.sql
│   ├── schema.sql
│   ├── supabase_setup.sql
│   └── migrations/
│
├── public/
│   ├── .htaccess
│   ├── index.php
│   ├── actions/
│   │   ├── change_password.php
│   │   ├── microsoft_callback.php
│   │   ├── microsoft_login.php
│   │   ├── process_contact.php
│   │   ├── process_forgot_password.php
│   │   ├── process_login.php
│   │   ├── process_register.php
│   │   └── update_profile.php
│   ├── api/
│   │   ├── chat_safety.php
│   │   ├── comments.php
│   │   ├── nexconn_profiles.php
│   │   ├── nexconn_token.php
│   │   ├── products.php
│   │   ├── ratings.php
│   │   ├── reports.php
│   │   ├── send_otp.php
│   │   └── send_reset_otp.php
│   ├── assets/
│   │   ├── css/custom.css
│   │   └── js/
│   │       ├── main.js
│   │       ├── nexconn-chat.bundle.js
│   │       └── reports.js
│   ├── images/
│   └── uploads/
│       ├── avatars/
│       └── products/
│
├── src/
│   ├── Controllers/
│   ├── Core/
│   │   ├── Controller.php
│   │   ├── Database.php
│   │   ├── Model.php
│   │   ├── Router.php
│   │   └── Session.php
│   ├── Middleware/auth.php
│   ├── Models/
│   ├── Services/
│   │   ├── ChatSafetyService.php
│   │   ├── MarketplaceSchema.php
│   │   ├── NexconnService.php
│   │   └── ResendService.php
│   └── js/nexconn-chat.js
│
└── views/
    ├── auth/
    ├── errors/
    ├── layouts/
    │   ├── header.php
    │   └── footer.php
    ├── pages/
    └── partials/


STEP 1 - PUT THE PROJECT IN XAMPP
---------------------------------
Place the IskoFinds folder in:

C:\xampp\htdocs\

Your final location should be:

C:\xampp\htdocs\IskoFinds\


STEP 2 - START XAMPP
--------------------
Open XAMPP Control Panel.

Start:
- Apache
- MySQL


STEP 3 - CREATE THE DATABASE
----------------------------
Open phpMyAdmin:

http://localhost/phpmyadmin/

Go to the SQL tab.

Copy and run the contents of database.sql.

This creates:

db_pupmarket

with:

users
inquiries


STEP 3A - ENABLE ACCOUNT-LINKED LISTINGS AND NEXCONN CHAT
---------------------------------------------------------
After creating the database, run:

database/migrations/2026_11_27_nexconn_marketplace_chat.sql

Run this migration once after creating the database. It adds Nexconn
identities to users and creates the marketplace_listings table used for
account-owned listings and seller chat links.

Then run:

database/migrations/2026_11_27_marketplace_reports.sql

This adds listing/seller reports, the moderation queue, and the admin flag.
Promote a trusted account in phpMyAdmin's SQL tab:

UPDATE users SET is_admin = 1 WHERE username = 'your_admin_username';

Only grant this to trusted moderators. The Reports page is available in the
navbar only to accounts with this flag.

Then run:

database/migrations/2026_11_27_seed_sample_listings.sql

This seeds the sample products under the development IskoFinds Test Seller
account. It is safe to run again without duplicating those samples.

Then run this migration to enable transaction options, multiple listing
photos, listing comments, and seller ratings on an existing database:

database/migrations/2026_11_28_marketplace_features.sql

Then run this migration to add threaded replies to listing comments:

database/migrations/2026_11_28_comment_replies.sql

Then run this migration to enable chat user blocking and keyword/profanity
auto-flagging on an existing MySQL database:

database/migrations/2026_11_30_chat_safety_features.sql

Fresh databases created with database.sql or database/mysql_setup.sql already
include the core tables, and the API also ensures the feature and chat-safety
schemas exist on MySQL when it runs.

Create a Nexconn app in the Nexconn Console, then add its App Key, App Secret,
and data-center region to the project-root .env file:

NEXCONN_APP_KEY=your_app_key
NEXCONN_APP_SECRET=your_app_secret
NEXCONN_REGION=SG

Use the region matching the app's Nexconn data center (SG, NA, or SA). The App
Secret is used only by PHP on the server and must never be put in JavaScript.
If you change the data center, use the matching client region supported by the
Nexconn SDK.

Install the JavaScript packages and build the browser chat bundle from the
project root (if you modify src/js/nexconn-chat.js):

npm install
npx esbuild src/js/nexconn-chat.js --bundle --format=esm --platform=browser --target=es2015 --minify --external:path --outfile=public/assets/js/nexconn-chat.bundle.js

Make sure Apache can write product images and avatars under public/uploads/products
and public/uploads/avatars.


STEP 4 - CONFIGURE THE DATABASE CONNECTION
------------------------------------------
Set database connection values in the project-root .env file. The default
XAMPP configuration uses MySQL; Supabase uses PostgreSQL. Do not put database
credentials in browser code or commit .env.

The app uses PDO prepared statements for either database driver.


STEP 5 - KEEP YOUR IMAGES
-------------------------
Product and UI images live in:

public/images/

The current frontend expects these files:

datastructuresinjava.jpg
mdm.jpg
oopreviewer.jpg
unifset.jpg
peunif.jpg
calc.jpg
mouse.jpg
bndpaper.jpg
mica.jpg
cookie.jpg
login-welcome.png
no-image.jpg


SUPABASE POSTGRESQL
-------------------
The application can use PostgreSQL through PDO. Before switching from MySQL:

1. Back up the MySQL database and migrate its data to Supabase.
2. For a new project with no data to import, run database/supabase_setup.sql
   in the Supabase SQL Editor. If you already ran an earlier IskoFinds
   Supabase schema, back up the project and run
   database/migrations/2026_11_30_upgrade_supabase_schema.sql instead. To enable
   chat user blocking and keyword/profanity auto-flagging on Supabase, also run
   database/migrations/2026_11_30_chat_safety_supabase.sql in the Supabase SQL
   Editor. If your MySQL migration tool creates PostgreSQL tables, do not run
   the initial setup script first; compare the imported schema with
   database/supabase_setup.sql and adjust any differences.
3. Ensure the PHP runtime has pdo_pgsql enabled. XAMPP's php.ini is normally
   C:\xampp\php\php.ini; restart Apache after changing extensions.
4. Set these values in the project-root .env, including your database
   password. Never commit .env or expose the password in browser code:

   DB_CONNECTION=pgsql
   SUPABASE_DB_HOST=aws-1-ap-southeast-1.pooler.supabase.com
   SUPABASE_DB_PORT=5432
   SUPABASE_DB_NAME=postgres
   SUPABASE_DB_USER=postgres.your_project_ref
   SUPABASE_DB_PASSWORD=your_database_password
   SUPABASE_DB_SSLMODE=require

The PostgreSQL schema is not automatically migrated from MySQL. Keep the
MySQL backup until the Supabase data and application flows have been verified.
To promote a trusted moderator in PostgreSQL, run:

   UPDATE users SET is_admin = TRUE WHERE username = 'your_admin_username';


VERCEL DEPLOYMENT
-----------------
1. In the Supabase SQL Editor, run:
   - database/supabase_setup.sql (or 2026_11_30_upgrade_supabase_schema.sql)
   - database/migrations/2026_11_30_chat_safety_supabase.sql
   - database/migrations/2026_11_30_marketplace_transactions.sql
   - database/migrations/2026_11_30_vercel_php_sessions.sql
2. In Supabase Storage, create a public bucket named `pupmarket-uploads`.
3. In Vercel Project Settings -> Environment Variables, add:
   - DB_CONNECTION=pgsql
   - SUPABASE_DB_HOST, SUPABASE_DB_PORT, SUPABASE_DB_NAME, SUPABASE_DB_USER, SUPABASE_DB_PASSWORD, SUPABASE_DB_SSLMODE=require
   - SUPABASE_URL, SUPABASE_SERVICE_ROLE_KEY, SUPABASE_STORAGE_BUCKET=pupmarket-uploads
   - NEXCONN_APP_KEY, NEXCONN_APP_SECRET, NEXCONN_REGION
   - RESEND_API_KEY, RESEND_FROM_EMAIL
4. Push to GitHub and import the repository in Vercel. `vercel.json` and `api/index.php` handle routing, `DatabaseSessionHandler` stores PHP sessions in `php_sessions`, and `StorageService` uploads compressed WebP images to Supabase Storage.


STEP 6 - FRONTEND CSS AND JAVASCRIPT
------------------------------------
Styles and scripts are served from:

public/assets/css/custom.css
public/assets/js/main.js
public/assets/js/reports.js
public/assets/js/nexconn-chat.bundle.js


STEP 7 - OPEN THE WEBSITE
-------------------------
Do NOT open PHP files directly from disk.

Use Apache through a browser:

http://localhost/IskoFinds/


TESTING
-------

A. REGISTER

Open:

http://localhost/IskoFinds/register.php

Create a test account.

Then check your database (`users` table).

The account should appear there with a hashed password.

Registration requires an @iskolarngbayan.pup.edu.ph email and a password of
at least 6 characters.


B. LOGIN

Open:

http://localhost/IskoFinds/login.php

Use your registered @iskolarngbayan.pup.edu.ph email and password.

After successful login, you will be redirected to the home page.


C. LOGOUT

Click Sign Out.

The PHP session is destroyed and you are returned to login.php.


D. CONTACT FORM

Open:

http://localhost/IskoFinds/contact.php

Submit an inquiry, then check the `inquiries` table.


IMPORTANT NOTE ABOUT PRODUCTS AND CHAT
--------------------------------------
The sample products are stored in the configured database under the
development IskoFinds Test Seller account. Listings posted by signed-in users
are also saved there with their seller account, and the Contact Seller action
opens a Nexconn direct chat. Product listings are loaded from the database,
not browser localStorage.

The product catalog supports selling, trading, renting, and borrowing, along
with server-side search, category and transaction filtering, sorting, and
pagination. Listings support up to five JPG, PNG, or WEBP photos (2MB each).
Signed-in users can manage their own listings from My Listings, including
editing details or replacing photos and deleting listings. Students can comment on listings, reply to
comment threads, and leave seller ratings with optional feedback. These
actions use the site's CSRF protection. Signed-in users can also report a
listing or seller; moderators can review, dismiss, or action reports from the
Moderation page.

CHAT SAFETY (BLOCKING & AUTO-FLAGGING)
--------------------------------------
The Chats page includes user blocking and automatic keyword/profanity
flagging:
- Users can block or unblock conversation partners from the chat toolbar or
  manage their blocked list in the Blocked Users modal. Blocked users cannot
  initiate new listing chats or send messages in blocked conversations.
- Outgoing and incoming chat messages are automatically checked against
  configured profanity and scam/off-platform keyword rules. Flagged messages are
  logged to chat_flagged_messages and can be reviewed, actioned, or dismissed by
  admins under Auto-Flagged Chat Messages on the Moderation page.


WHY LAYOUT VIEWS ARE USED
-------------------------
Repeated page chrome is modularized in:

views/layouts/header.php
views/layouts/footer.php

Controllers render pages via `App\Core\Controller::view()` (`src/Core/Controller.php`),
which wraps page templates in `views/pages/` with the shared header and footer.


PHP DATABASE FEATURES USED
---------------------------
- PDO
- Prepared statements
- INSERT query
- SELECT query
- password_hash()
- password_verify()
- PHP sessions
- POST forms
- PHP include/require
- Basic server-side validation


PHP REQUEST FLOW
----------------
Routes are dispatched by `public/index.php` and `src/Core/Router.php` to
controllers in `src/Controllers/`, while form/API endpoints live under
`public/actions/` and `public/api/`:

<form method="POST" action="actions/process_contact.php">
        ↓
$_POST values
        ↓
PDO connection (App\Core\Database / config/database.php)
        ↓
Prepared SQL query
        ↓
Configured database (MySQL or Supabase PostgreSQL)

Contact form  -> public/actions/process_contact.php  -> INSERT into inquiries
Register form -> public/actions/process_register.php -> INSERT into users
Login form    -> public/actions/process_login.php    -> SELECT from users -> $_SESSION

Prepared statements are used so form values are handled safely.
