# 💸 CashFlow – Personal Finance Tracker (PHP + MySQL)

A personal finance web app where each user creates their own account and manages their own income, expenses, budgets and savings goals, with charts and downloadable reports.

## ✨ Features
- **Accounts:** register, sign in, sign out, edit profile (name, email, country, currency), change password
- **Dashboard:** monthly income, expenses, remaining balance, total savings, budget alerts, category chart, recent transactions
- **Income & expenses:** add, edit and delete records by category
- **Budgets:** monthly limit per category with progress bars and warnings at 80% and 100%
- **Reports:** SQL-powered charts (expenses by category, income vs expenses, weekly and monthly trends), **CSV download** and **print / save as PDF**
- **Savings goals:** create goals, add savings, track progress
- **History:** filter all transactions by date, category and type
- Light / dark mode and 60+ countries and currencies

## 🛠 Tech stack
PHP 8 (PDO, sessions) · MySQL / MariaDB · vanilla JavaScript · Chart.js (bundled in `assets/`, works offline)

## 📁 Structure
```
cashflow/
├── index.html        # Frontend (single page app)
├── assets/chart.umd.js
├── api/db.php        # Database connection settings
├── api/index.php     # Auth, CRUD and report endpoints
└── schema.sql        # Database tables
```

## 🚀 Run with XAMPP
1. Start **Apache** and **MySQL** in XAMPP.
2. Copy the files into `C:\xampp\htdocs\cashflow\` so that `index.html` sits **directly inside** `cashflow`.
3. Open `http://localhost/phpmyadmin` → **Import** → choose `schema.sql` → **Go**.
4. If your MySQL root has a password, edit `api/db.php`.
5. Open **http://localhost/cashflow/** and create an account.

No Apache? Run `php -S localhost:8000` in the project folder and open http://localhost:8000 (MySQL must be running).

## 🔒 Security
Passwords hashed with `password_hash()` · prepared statements everywhere · every query limited to the signed-in user · HttpOnly session cookie, session ID regenerated at login · category, amount and date validation · CSV export protected against spreadsheet formula injection.
Before going public: use HTTPS, a dedicated MySQL user (not `root`) and login rate limiting.

## 📄 License
MIT – see [LICENSE](LICENSE). Replace `YOUR NAME` in it with your own.
