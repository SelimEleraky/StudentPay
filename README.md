# StudentPay

One student card for payments, automatic discounts and loyalty rewards.

StudentPay is a demo (MVP) I built of a student-only prepaid card and app for Egypt. Students pay as normal, and their discounts apply by themselves, with no codes. Some deals are only for students of a particular university.

> **This is a demo.** All money is test money and the card numbers are not real. It is not connected to any bank or payment network, and the merchants shown are examples, not partners. Please don't enter real ID, passport or phone numbers.

## What you can do

- **Sign up and log in** with a username and password, as an Egyptian or international student
- **Get a virtual card**, starting with 1,000 EGP and 1,000 points
- **Pay** at a merchant with the student discount applied automatically, earning 1 point per EGP paid
- **Redeem vouchers** with points, including exclusive ones for your university
- **Send money** to another student by username
- **Top up** through InstaPay or Fawry (simulated)
- **Earn Green Points** by bringing your own cup, and use 50 of them to plant a tree (recorded in the app only)
- **Check your activity** in one history list

## How it works

I kept it simple: the front end is a single HTML page using plain JavaScript, the back end is a single PHP file, and the data is stored in SQLite. There is no framework and no build step.

The page sends requests to `api.php`, which checks them, updates the database and sends back JSON.

## Files

| File | What it does |
|---|---|
| `index.html` | The app itself. I put the layout, styling and JavaScript here: all the screens, form checks, the interactive card and the calls to the back end. |
| `api.php` | The back end. I use it for accounts, log-in sessions, payments, transfers, top-ups, vouchers and trees. My merchants, discounts and universities are listed here too. |
| `manifest.json` | Lets the site be added to a phone's home screen with its own name and colors. |
| `data/.htaccess` | Blocks web access to the database folder on Apache servers. |

The database, `studentpay.sqlite`, is created automatically on first use, so I don't include it in the repository.

## Run it locally

You need PHP 7.4 or newer with the `pdo_sqlite` and `mbstring` extensions.

```bash
php -S localhost:8000
```

Then open http://localhost:8000. Use this for local testing only, because PHP's built-in server ignores `.htaccess`.

## Security

- Passwords are hashed, and session tokens are stored only as hashes
- Database queries that take user input use prepared statements
- Money is stored as whole piastres to avoid rounding errors

It is still a demo and isn't ready for real money.
