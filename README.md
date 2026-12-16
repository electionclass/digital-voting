# Alwasim Voting Digital — Verifiable Classroom Voting

Alwasim Voting Digital is a PHP/MySQL web application for a classroom voting simulation. It goes beyond a basic ballot by combining a configurable candidate slate, a time-limited correction period, a personal receipt, a hash-linked audit ledger, and automatically refreshed aggregate results.

> **Academic prototype only.** This project is not suitable for public elections, legally binding votes, or other high-stakes decisions. It does not provide cryptographic ballot anonymity, coercion resistance, independent election certification, or protection against a fully compromised application server/database.

## What makes this version different

1. **Structured candidate slate** — administrators can manage up to five active candidates. A voter selects one candidate for each ballot.
2. **Correction window** — each new ballot has a configurable 10–15 minute correction period (default: 15 minutes). A correction replaces the active selection, increments its revision counter, and does not restart the deadline.
3. **Live aggregate results** — results refresh automatically every eight seconds. Submitted totals include provisional ballots; finalized totals include ballots whose correction window has ended.
4. **Personal receipt and device notification** — the voter receives a unique receipt reference and sees the submitted choice, submission time, and correction deadline. The page can display a browser/device notification after permission is granted.
5. **Verification history** — the voter can review their own submission, corrections, and finalization events.
6. **Hash-linked audit ledger** — each event is HMAC-SHA-256 signed and chained to the previous event for that ballot. Administrators can verify chains and export the event ledger as CSV.
7. **Two verification visibility modes** — private mode keeps voter names separate from candidate choices in the interface; instructor mode exposes finalized voter-to-choice mappings to administrators only, for consent-based classroom verification.

## Technology

- PHP 8.1+ (developed and syntax-checked with PHP 8.4)
- MySQL 5.7+ / MariaDB with InnoDB and `utf8mb4`
- PDO MySQL extension (`pdo_mysql`)
- Apache (XAMPP or compatible shared hosting)
- HTML, CSS, vanilla JavaScript, browser Notification API, and a small service worker

No Composer packages are required.

## Project structure

```text
Alwasim Voting Digital/
├── assets/
│   ├── app.js                   # Shared browser behavior
│   ├── results.js               # Live result polling and rendering
│   ├── receipt-notification.js  # Device notification UX
│   ├── alwasim-voting-icon.svg     # App/notification icon
│   ├── style.css                # Main styles
│   └── chatbot.*                # FAQ assistant assets
├── config/
│   ├── config.php               # Session, PDO, CSRF, app helpers
│   ├── database.local.example.php
│   └── config_ai.example.php
├── database/
│   ├── schema.sql               # Fresh-install schema (destructive reset)
│   ├── migrations/
│   │   ├── upgrade_registration.sql
│   │   └── upgrade_voting_verification.sql
│   └── optional/
│       ├── candidate_profile_update.sql
│       └── chatbot_setup.sql
├── docs/
│   ├── ARCHITECTURE.md
│   ├── DEPLOYMENT.md
│   ├── DEMO_GUIDE.md
│   ├── DOKUMENTASI_PROYEK_ID.md
│   ├── SECURITY_AND_ETHICS.md
│   └── CHANGELOG.md
├── lib/voting.php               # Correction, finalization, and audit logic
├── admin.php                    # Candidate slate and election settings
├── audit.php                    # Admin integrity verification and CSV export
├── candidate_action.php         # Candidate-management endpoint
├── dashboard.php
├── history.php                  # Voter-only history
├── results.php / results_data.php
├── vote.php / confirm.php / submit_vote.php
├── thank_you.php                # Personal receipt and notification control
├── login.php / register.php / logout.php
├── service-worker.js            # Notification display/click handling
└── README.md
```

## Fresh installation (XAMPP)

1. Install XAMPP with PHP 8.1+ and MySQL/MariaDB. Ensure `pdo_mysql` is enabled.
2. Copy the project folder to `C:\xampp\htdocs\Alwasim_Voting_Digital`.
3. Start Apache and MySQL from XAMPP Control Panel.
4. Open phpMyAdmin at `http://localhost/phpmyadmin`.
5. Import `database/schema.sql` into a fresh installation.
6. Copy `config/database.local.example.php` to `config/database.local.php` and set the database name, username, password, and a unique random `integrity_key`. Keep `environment` as `local`; set it to `production` on the deployed server.
7. Open `http://localhost/Alwasim_Voting_Digital/`.

`database/schema.sql` drops and recreates the application's tables. Import it **only into a new/empty project database**. Never import it over a database that contains records you need to preserve.

### Demo accounts

| Role | Username | Password |
|---|---|---|
| Voter | `voter1` | `voter123` |
| Administrator | `admin` | `admin123` |

These are classroom demo credentials. Replace the passwords and remove/disable demo accounts before any external deployment.

## Upgrade an existing Alwasim Voting Digital database

Do **not** import `database/schema.sql` over an existing database.

1. Back up the existing database using phpMyAdmin Export.
2. Confirm that `users.nik_hash` and `users.address` exist. If they do not, run `database/migrations/upgrade_registration.sql` once.
3. Confirm that candidate profile fields `position`, `vision`, and `mission` exist. If they do not, run `database/optional/candidate_profile_update.sql` once.
4. Run `database/migrations/upgrade_voting_verification.sql` once. It adds receipt references, correction/finalization fields, and the audit table while preserving old vote rows.
5. Install the updated PHP/assets files.
6. Configure `config/database.local.php` and set a unique random integrity key.
7. Open the site and test using non-real/fake voter data.

The upgrade marks pre-existing votes as locked legacy records. It cannot recreate audit events or correction history that were never recorded by the old application. Their historical integrity chain will therefore be identified as unavailable rather than falsely certified.

## Voting rules and lifecycle

- There is one ballot per voter account.
- The ballot contains one selection from 2–5 active candidates.
- A new ballot receives a 10–15 minute correction deadline (default 15 minutes).
- During the window, the voter can replace the active selection. The initial deadline remains unchanged.
- Every submission and correction appends an audit event. When the deadline passes, the system appends a finalization event.
- The server rejects corrections after the deadline even if a page has remained open. A page request processes due finalizations; no cron job is needed to enforce the deadline.
- The live results page distinguishes all submitted ballots from finalized ballots.

## Phone/browser notifications

The confirmation page displays the exact recorded choice and provides a button to grant browser notification permission. When permission is already granted, the page can show the confirmation automatically. Device notifications require HTTPS (or localhost for development), browser support, and user permission.

**This build does not send SMS, WhatsApp messages, or remote background push notifications.** The service worker can display a notification while the site is being used, but a real push system that can notify a closed browser requires push subscriptions, VAPID keys, server-side push delivery, and a compatible hosting environment. Do not describe the current feature as guaranteed background push.

## Important privacy and integrity notes

- The voter can always see their own selected candidate and personal history.
- By default, aggregate results and the admin audit screen do not display a voter name beside a candidate choice. Admins may enable a restricted instructor verification mode for finalized ballots only, and only with informed participant consent.
- The existing `votes.voter_id` relationship remains in the database to enforce one ballot per account. A database administrator with direct access can technically correlate a voter account with its ballot. This is **pseudonymous presentation, not cryptographic anonymity**.
- The HMAC ledger is tamper-evident when the application key remains secret. It is not tamper-proof: a fully compromised server, stolen key, malicious administrator with server access, or altered backups can undermine it.
- For stronger assurance, store periodic ledger-head hashes outside the application, protect the key separately from the database, restrict administrator access, and perform independent audits.
- Use fake names, NIKs, addresses, and test data. Do not upload real identity documents or sensitive voter data for a classroom demo.

## Chatbot

The existing FAQ chatbot is retained. Import `database/optional/chatbot_setup.sql` once to initialize its FAQ tables. The AI integration is optional; use `config/config_ai.example.php` as a template and keep any real API key private. The voting features do not depend on the chatbot.

## Documentation

- [Architecture and data model](docs/ARCHITECTURE.md)
- [Deployment and hosting checklist](docs/DEPLOYMENT.md)
- [Classroom demonstration script](docs/DEMO_GUIDE.md)
- [Security, verification, and voting ethics](docs/SECURITY_AND_ETHICS.md)

## Validation performed for this delivery

- PHP syntax check (`php -l`) passed for every PHP file in the project.
- Manual code review covered submission, correction, finalization, candidate management, audit-chain verification, and live-results endpoints.
- A database-backed end-to-end run was not performed in this environment because the PHP runtime does not have the `pdo_mysql` extension and no project database connection was available. Complete the local/hosting acceptance tests in `docs/DEMO_GUIDE.md` before presenting or deploying.

## Indonesian project documentation

For the Group 2 project narrative, feature explanations, workflow, database tables, verification design, ethics, test cases, and presentation summary, see `docs/DOKUMENTASI_PROYEK_ID.md`.
