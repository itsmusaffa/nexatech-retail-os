# Security Policy

## Supported Versions

| Version | Supported          |
| ------- | ------------------ |
| 1.0.x   | :white_check_mark: |

## Built-in Security Controls
- **Parameterized Queries:** All database interactions enforce native PDO prepared statements with emulated prepares disabled.
- **CSRF & XSS Mitigation:** Cryptographically secure per-session tokens protect state-changing endpoints alongside strict UTF-8 context escaping.
- **Brute-Force & Session Protection:** Bcrypt password hashing, HttpOnly + SameSite=Strict cookies, session regeneration on login, and rate-limited authentication.
- **Upload Isolation:** MIME-type validation via fileinfo and script execution disabled inside assets/uploads/.

## Reporting a Vulnerability
If you discover a security issue, please open a private security advisory on GitHub rather than disclosing it publicly. Before deploying to production, always rotate the default administrator password in config/db.php and the admin panel.