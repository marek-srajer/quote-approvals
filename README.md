# Quote approvals ("Okna Pod Lesem")

A demo web app: a fictional window and door installer builds price quotes from a price list, sends them to customers as a link, and the customer approves, returns with a comment, or declines them online. Three roles (owner, technician, customer), quote versions, a full history, discount approval, print/PDF view, Czech and English UI.

Live demo: https://nabidky.mareksrajer.cz

The company and all people in the demo data are made up. No e-mails are sent. Every visitor gets a private copy of the data that is deleted after 24 hours.

## Roles

| Role | Can |
|---|---|
| Owner | everything: all quotes, price list, company settings, approves discounts above the limit, sees the money overview |
| Technician | creates and edits their own quotes; a discount above the limit (default 10 %) waits for the owner and the quote cannot be sent until then; reads the price list |
| Customer | opens a secret link (no login), sees only that quote, approves it (types their name), returns it with a comment or declines; can read earlier versions |

Roles are checked on the server for every action, not only by hiding buttons.

## Architecture

- Frontend: React 19 + TypeScript (strict), built with Vite. Only `react` and `react-dom` at runtime. Own hash router, own CSS, no UI library.
- Backend: PHP 8 JSON API in `api/index.php` with small classes in `api/lib/`, SQLite through PDO (prepared statements only), no Composer.
- Sandbox: the first visit creates a random id (cookie `nab_sb`, HttpOnly, SameSite=Lax, Secure over https) and copies a seeded SQLite file from a template. Copies idle for 24 hours are deleted during normal requests (no cron); above 300 copies the least recently active ones go first. The language of the seed data is fixed when the copy is created.
- Customer link: `<sandboxId>.<quoteKey>` (16 + 32 hex characters, 128-bit random quote key). It works without a cookie in any browser, and a key with another copy's id is rejected.
- Money: one rule for PHP and TypeScript (integer hundredths, round half up, VAT per whole quote), verified by shared cases in `shared/money-cases.json`.
- Versions: editing a sent quote creates a new in-progress version; the customer keeps seeing the last sent version until it is sent again. Expiry is computed on read.
- Writes need the header `X-Nabidky: 1` and, when present, an `Origin` equal to the host (CSRF). `api/data/` is denied by `.htaccess`; the root `.htaccess` sets `X-Robots-Tag: noindex, nofollow`.

## Run it

```
npm install
./dev.sh          # PHP API on 127.0.0.1:8773 and Vite on 127.0.0.1:5173
```

Open http://127.0.0.1:5173/. Requires Node 20+ and PHP 8.1+ with `pdo_sqlite`.

Production build (static files plus the API in one folder):

```
npm run build     # output in dist/, including dist/api
php -S 127.0.0.1:8773 -t dist
```

To deploy, copy the contents of `dist/` to any PHP host where the `api/data/` folder is writable.

## Tests

```
npm test               # Vitest: money cases, formatting
npm run typecheck      # tsc --noEmit
php api/tests.php      # money, sandbox, quotes (roles, versions, history), HTTP (starts php -S on 8773; the runner needs PHP 8.4+)
php api/tests.php money    # one section: money | sandbox | quotes | http
```

## Known limits

- It is a demo: no e-mail is sent, no passwords, no payments, no invoices, one company.
- SQLite with one file per visitor is fine for a demo, not for heavy concurrent use of one copy.
- Price list changes do not touch quotes already created (lines are copied).
- Quotes are never deleted, only copied; there is no search over history entries.
- The HTTP test runner uses `http_get_last_response_headers()` (PHP 8.4+); the app itself runs on PHP 8.1+.
- Print/PDF uses the browser's print dialog and an A4 stylesheet; no server-side PDF.
