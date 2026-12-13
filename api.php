<?php
/*
 * StudentPay MVP - backend API
 * Requirements: PHP 7.4+ with pdo_sqlite (enabled on almost every shared host)
 * All money is stored as integer piastres (1 EGP = 100 piastres) to avoid rounding errors.
 */

declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

const START_BALANCE_EGP = 1000;
const START_POINTS = 1000;
const POINTS_PER_EGP = 1;          // loyalty points earned per 1 EGP paid at a merchant
const MAX_TRANSFER_EGP = 100000;
const GREEN_POINTS_PER_CUP = 5;    // green points earned when a student pays with their own cup
const GREEN_POINTS_PER_TREE = 50;  // green points needed to plant one tree
const DB_FILE = 'studentpay.sqlite';

// ---------- Merchants and their vouchers for ALL students ----------
function merchants(): array {
    return [
        'beanos' => [
            'name' => "Beano's Cafe", 'short' => 'BC', 'color' => '#7A3E1D', 'discount' => 15,
            'vouchers' => [
                ['id' => 'beanos-drink',  'title' => 'Free hot drink (any size)', 'cost' => 300],
                ['id' => 'beanos-50',     'title' => '50 EGP off your order',     'cost' => 450],
                ['id' => 'beanos-combo',  'title' => 'Drink + pastry combo',      'cost' => 650],
            ],
        ],
        'saints' => [
            'name' => 'Saints', 'short' => 'SA', 'color' => '#1F4E5F', 'discount' => 10,
            'vouchers' => [
                ['id' => 'saints-dessert', 'title' => 'Free dessert',             'cost' => 350],
                ['id' => 'saints-75',      'title' => '75 EGP off your bill',     'cost' => 600],
                ['id' => 'saints-meal',    'title' => 'Free main dish',           'cost' => 900],
            ],
        ],
        'koffee' => [
            'name' => 'Koffee Kulture', 'short' => 'KK', 'color' => '#B5562A', 'discount' => 12,
            'vouchers' => [
                ['id' => 'koffee-espresso', 'title' => 'Free espresso drink',     'cost' => 250],
                ['id' => 'koffee-bogo',     'title' => 'Buy 1 get 1 free',        'cost' => 500],
                ['id' => 'koffee-100',      'title' => '100 EGP off your order',  'cost' => 800],
            ],
        ],
        'starbucks' => [
            'name' => 'Starbucks', 'short' => 'SB', 'color' => '#0B6B48', 'discount' => 10,
            'vouchers' => [
                ['id' => 'sbx-tall',     'title' => 'Free tall beverage',          'cost' => 400],
                ['id' => 'sbx-upsize',   'title' => 'Free size upgrade x3',        'cost' => 200],
                ['id' => 'sbx-grande',   'title' => 'Free grande beverage + snack','cost' => 950],
            ],
        ],
    ];
}

// Egypt's 27 governorates (a tree can be planted in any of them)
function governorates(): array {
    return ['Cairo', 'Giza', 'Alexandria', 'Qalyubia', 'Port Said', 'Suez', 'Dakahlia', 'Sharqia', 'Gharbia', 'Monufia',
            'Beheira', 'Kafr El Sheikh', 'Damietta', 'Ismailia', 'Fayoum', 'Beni Suef', 'Minya', 'Assiut', 'Sohag',
            'Qena', 'Luxor', 'Aswan', 'Red Sea', 'New Valley', 'Matrouh', 'North Sinai', 'South Sinai'];
}

// ---------- Universities and their EXCLUSIVE vouchers (only their students see these) ----------
function universities(): array {
    return [
        'eslsca' => ['name' => 'ESLSCA University', 'short' => 'ESLSCA', 'exclusives' => [
            ['id' => 'x-eslsca-1', 'merchant' => 'koffee',    'title' => 'Free latte during exam week',        'cost' => 200],
            ['id' => 'x-eslsca-2', 'merchant' => 'starbucks', 'title' => 'Grande drink + cookie',              'cost' => 500],
        ]],
        'cu' => ['name' => 'Cairo University', 'short' => 'CU', 'exclusives' => [
            ['id' => 'x-cu-1', 'merchant' => 'beanos', 'title' => 'Free iced coffee',                          'cost' => 250],
            ['id' => 'x-cu-2', 'merchant' => 'saints', 'title' => 'Group meal: 4 for the price of 3',          'cost' => 700],
        ]],
        'asu' => ['name' => 'Ain Shams University', 'short' => 'ASU', 'exclusives' => [
            ['id' => 'x-asu-1', 'merchant' => 'koffee', 'title' => 'Free cappuccino',                          'cost' => 220],
            ['id' => 'x-asu-2', 'merchant' => 'beanos', 'title' => '60 EGP off your order',                    'cost' => 380],
        ]],
        'auc' => ['name' => 'The American University in Cairo', 'short' => 'AUC', 'exclusives' => [
            ['id' => 'x-auc-1', 'merchant' => 'starbucks', 'title' => 'Free venti upgrade x5',                 'cost' => 300],
            ['id' => 'x-auc-2', 'merchant' => 'saints',    'title' => 'Free brunch plate',                     'cost' => 750],
        ]],
        'guc' => ['name' => 'German University in Cairo', 'short' => 'GUC', 'exclusives' => [
            ['id' => 'x-guc-1', 'merchant' => 'beanos',    'title' => '2 drinks for the price of 1',           'cost' => 350],
            ['id' => 'x-guc-2', 'merchant' => 'starbucks', 'title' => 'Free bakery item',                      'cost' => 250],
        ]],
        'bue' => ['name' => 'The British University in Egypt', 'short' => 'BUE', 'exclusives' => [
            ['id' => 'x-bue-1', 'merchant' => 'saints', 'title' => 'Free dessert platter',                     'cost' => 450],
            ['id' => 'x-bue-2', 'merchant' => 'koffee', 'title' => 'Free cold brew',                           'cost' => 260],
        ]],
        'miu' => ['name' => 'Misr International University', 'short' => 'MIU', 'exclusives' => [
            ['id' => 'x-miu-1', 'merchant' => 'starbucks', 'title' => 'Free tall drink',                       'cost' => 280],
            ['id' => 'x-miu-2', 'merchant' => 'beanos',    'title' => 'Free sandwich',                         'cost' => 420],
        ]],
        'helwan' => ['name' => 'Helwan University', 'short' => 'HU', 'exclusives' => [
            ['id' => 'x-helwan-1', 'merchant' => 'koffee', 'title' => '50% off any drink',                     'cost' => 200],
            ['id' => 'x-helwan-2', 'merchant' => 'saints', 'title' => 'Free side dish',                        'cost' => 300],
        ]],
        'alex' => ['name' => 'Alexandria University', 'short' => 'AU', 'exclusives' => [
            ['id' => 'x-alex-1', 'merchant' => 'beanos',    'title' => 'Free hot chocolate',                   'cost' => 240],
            ['id' => 'x-alex-2', 'merchant' => 'starbucks', 'title' => '75 EGP off your order',                'cost' => 520],
        ]],
        'nu' => ['name' => 'Nile University', 'short' => 'NU', 'exclusives' => [
            ['id' => 'x-nu-1', 'merchant' => 'saints', 'title' => 'Free pasta dish',                           'cost' => 600],
            ['id' => 'x-nu-2', 'merchant' => 'koffee', 'title' => 'Free pastry with any drink',                'cost' => 180],
        ]],
        'other' => ['name' => 'Other university', 'short' => 'UNI', 'exclusives' => []],
    ];
}

// Finds a voucher the given university's student is allowed to redeem.
function findVoucher(string $vid, string $uniKey): ?array {
    $ms = merchants();
    foreach ($ms as $mk => $m) {
        foreach ($m['vouchers'] as $v) {
            if ($v['id'] === $vid) { return $v + ['merchant' => $mk, 'merchant_name' => $m['name'], 'exclusive' => false]; }
        }
    }
    $u = universities()[$uniKey] ?? null;
    if ($u) {
        foreach ($u['exclusives'] as $v) {
            if ($v['id'] === $vid && isset($ms[$v['merchant']])) {
                return $v + ['merchant_name' => $ms[$v['merchant']]['name'], 'exclusive' => true];
            }
        }
    }
    return null;
}

// ---------- Helpers ----------
function out(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function fail(string $msg, int $code = 400, string $field = ''): void {
    out(['ok' => false, 'error' => $msg] + ($field !== '' ? ['field' => $field] : []), $code);
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) { return $pdo; }
    // Prefer a folder OUTSIDE the public web root (safest). Fall back to ./data (protected by .htaccess on Apache).
    $outside = dirname(__DIR__) . '/campuspay-data';
    if (is_dir($outside) || (is_writable(dirname(__DIR__)) && @mkdir($outside, 0755, true))) {
        $dir = $outside;
    } else {
        $dir = __DIR__ . '/data';
    }
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
    if (!is_writable($dir)) { fail('Server setup: the "data" folder must be writable (permission 755 or 775).', 500); }
    $pdo = new PDO('sqlite:' . $dir . '/' . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL,
        username_key TEXT NOT NULL UNIQUE,
        pass_hash TEXT NOT NULL,
        egyptian INTEGER NOT NULL,
        national_id TEXT UNIQUE,
        passport TEXT UNIQUE,
        phone TEXT NOT NULL UNIQUE,
        university TEXT NOT NULL,
        student_id TEXT NOT NULL,
        balance INTEGER NOT NULL,
        points INTEGER NOT NULL,
        card_pan TEXT NOT NULL,
        card_exp TEXT NOT NULL,
        card_cvv TEXT NOT NULL,
        created_at TEXT NOT NULL,
        UNIQUE (university, student_id))');
    $pdo->exec('CREATE TABLE IF NOT EXISTS sessions (
        token_hash TEXT PRIMARY KEY,
        user_id INTEGER NOT NULL REFERENCES users(id),
        created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS transactions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        type TEXT NOT NULL,
        amount INTEGER NOT NULL DEFAULT 0,
        points INTEGER NOT NULL DEFAULT 0,
        title TEXT NOT NULL,
        detail TEXT NOT NULL DEFAULT "",
        created_at TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS tx_user ON transactions(user_id, id)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        voucher_key TEXT NOT NULL,
        merchant TEXT NOT NULL,
        title TEXT NOT NULL,
        cost INTEGER NOT NULL,
        exclusive INTEGER NOT NULL DEFAULT 0,
        code TEXT NOT NULL UNIQUE,
        used INTEGER NOT NULL DEFAULT 0,
        created_at TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS trees (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id),
        governorate TEXT NOT NULL,
        cost INTEGER NOT NULL,
        created_at TEXT NOT NULL)');
    // Upgrade older databases: green points column
    $hasGreen = false;
    foreach ($pdo->query('PRAGMA table_info(users)') as $col) { if ($col['name'] === 'green_points') { $hasGreen = true; } }
    if (!$hasGreen) { $pdo->exec('ALTER TABLE users ADD COLUMN green_points INTEGER NOT NULL DEFAULT 0'); }
    return $pdo;
}

// Demo card details. Prefix 9818 is outside every payment network, so these can never work as a real card.
function newCard(): array {
    $pan = '9818';
    for ($i = 0; $i < 12; $i++) { $pan .= (string) random_int(0, 9); }
    $exp = gmdate('m/y', strtotime('+4 years'));
    $cvv = str_pad((string) random_int(0, 999), 3, '0', STR_PAD_LEFT);
    return [$pan, $exp, $cvv];
}

function now(): string { return gmdate('Y-m-d\TH:i:s\Z'); }

function addTx(int $uid, string $type, int $amount, int $points, string $title, string $detail = ''): void {
    $st = db()->prepare('INSERT INTO transactions (user_id, type, amount, points, title, detail, created_at) VALUES (?,?,?,?,?,?,?)');
    $st->execute([$uid, $type, $amount, $points, $title, $detail, now()]);
}

function parseMoney($v): int {
    if (!is_numeric($v)) { fail('Enter a valid amount.'); }
    $p = (int) round(((float) $v) * 100);
    if ($p <= 0) { fail('Amount must be more than 0.'); }
    return $p;
}

function cleanText($v): string {
    return trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $v));
}

// ---------- Validation (same rules as the sign-up form) ----------
function normUsername(string $u): string { return trim(preg_replace('/\s+/u', ' ', $u)); }
function usernameKey(string $u): string { return mb_strtolower(normUsername($u)); }

function checkUsername(string $u): string {
    $u = normUsername($u);
    $len = mb_strlen($u);
    if ($len < 3 || $len > 30) { fail('Username must be 3 to 30 characters.', 400, 'username'); }
    if (!preg_match('/^\p{L}/u', $u)) { fail('Username must start with a letter.', 400, 'username'); }
    if (!preg_match('/^[\p{L}\p{N} ._\-]+$/u', $u)) { fail('Username can only use letters, numbers, spaces, dots, dashes or underscores.', 400, 'username'); }
    return $u;
}

function checkPassword(string $p, string $username): void {
    $len = strlen($p);
    if ($len < 8 || $len > 72) { fail('Password must be 8 to 72 characters.', 400, 'password'); }
    if (!preg_match('/\p{L}/u', $p) || !preg_match('/\d/', $p)) { fail('Password needs at least one letter and one number.', 400, 'password'); }
    if (mb_strtolower($p) === usernameKey($username)) { fail('Password cannot be the same as your username.', 400, 'password'); }
}

// Egyptian National ID: 14 digits = century(2/3) + YYMMDD + governorate(2) + serial(4) + check digit
function checkNationalId(string $n): string {
    if (!preg_match('/^\d+$/', $n)) { fail('National ID must contain numbers only.', 400, 'national_id'); }
    if (strlen($n) !== 14) { fail('National ID must be exactly 14 digits.', 400, 'national_id'); }
    $century = $n[0] === '2' ? 1900 : ($n[0] === '3' ? 2000 : 0);
    if (!$century) { fail('National ID must start with 2 or 3.', 400, 'national_id'); }
    $y = $century + (int) substr($n, 1, 2); $m = (int) substr($n, 3, 2); $d = (int) substr($n, 5, 2);
    if (!checkdate($m, $d, $y)) { fail('The birth date inside this National ID is not valid.', 400, 'national_id'); }
    $age = (int) date('Y') - $y - ((int) date('md') < (int) sprintf('%02d%02d', $m, $d) ? 1 : 0);
    if ($age < 15 || $age > 80) { fail('The birth date inside this National ID is not valid for a student.', 400, 'national_id'); }
    $gov = (int) substr($n, 7, 2);
    $okGov = in_array($gov, [1, 2, 3, 4, 11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 23, 24, 25, 26, 27, 28, 29, 31, 32, 33, 34, 35, 88], true);
    if (!$okGov) { fail('The governorate code in this National ID is not valid.', 400, 'national_id'); }
    return $n;
}

function checkPassport(string $p): string {
    $p = strtoupper(preg_replace('/\s+/', '', $p));
    if (!preg_match('/^[A-Z0-9]{6,9}$/', $p)) { fail('Passport number must be 6 to 9 letters or numbers, no symbols.', 400, 'passport'); }
    if (!preg_match('/\d/', $p)) { fail('Passport number must include numbers.', 400, 'passport'); }
    return $p;
}

function checkPhone(string $p, bool $egyptian): string {
    $raw = preg_replace('/[\s\-()]/', '', $p);
    if ($raw === '') { fail('Enter your phone number.', 400, 'phone'); }
    if (!preg_match('/^\+?\d+$/', $raw)) { fail('Phone number can only contain numbers (and + at the start).', 400, 'phone'); }
    if (preg_match('/^(?:\+20|0020|20)?0?(1[0125]\d{8})$/', $raw, $m)) { return '0' . $m[1]; }
    if ($egyptian) { fail('Enter a valid Egyptian mobile number, e.g. 010 1234 5678.', 400, 'phone'); }
    if (preg_match('/^\+\d{8,15}$/', $raw)) { return $raw; }
    fail('Enter an Egyptian mobile (010...) or an international number starting with +.', 400, 'phone');
    return '';
}

function checkStudentId(string $s): string {
    $s = strtoupper(preg_replace('/\s+/', '', $s));
    if (!preg_match('/^[A-Z0-9]{4,20}$/', $s)) { fail('University ID must be 4 to 20 letters or numbers, no symbols.', 400, 'student_id'); }
    if (!preg_match('/\d/', $s)) { fail('University ID must include numbers.', 400, 'student_id'); }
    return $s;
}

function maskPhone(string $p): string {
    $n = strlen($p);
    return $n > 5 ? substr($p, 0, 3) . str_repeat('*', $n - 5) . substr($p, -2) : $p;
}

function currentUser(): array {
    $token = $_SERVER['HTTP_X_TOKEN'] ?? '';
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) { fail('Please sign in again.', 401); }
    $st = db()->prepare('SELECT u.* FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    $u = $st->fetch();
    if (!$u) { fail('Please sign in again.', 401); }
    return $u;
}

function newSession(int $uid): string {
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO sessions (token_hash, user_id, created_at) VALUES (?,?,?)')->execute([hash('sha256', $token), $uid, now()]);
    return $token;
}

// What the logged-in student gets back. Never includes password, National ID or passport.
function userPayload(int $uid): array {
    $pdo = db();
    $st = $pdo->prepare('SELECT id, username, egyptian, phone, university, student_id, balance, points, green_points, card_pan, card_exp, card_cvv, created_at FROM users WHERE id = ?');
    $st->execute([$uid]);
    $u = $st->fetch();
    $u['phone'] = maskPhone($u['phone']);
    $tx = $pdo->prepare('SELECT id, type, amount, points, title, detail, created_at FROM transactions WHERE user_id = ? ORDER BY id DESC LIMIT 60');
    $tx->execute([$uid]);
    $vc = $pdo->prepare('SELECT id, voucher_key, merchant, title, cost, exclusive, code, used, created_at FROM vouchers WHERE user_id = ? ORDER BY id DESC');
    $vc->execute([$uid]);
    $tr = $pdo->prepare('SELECT id, governorate, cost, created_at FROM trees WHERE user_id = ? ORDER BY id DESC');
    $tr->execute([$uid]);
    return ['user' => $u, 'transactions' => $tx->fetchAll(), 'vouchers' => $vc->fetchAll(), 'trees' => $tr->fetchAll()];
}

// ---------- Router ----------
$input = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$action = (string) ($input['action'] ?? ($_GET['action'] ?? ''));

try {
    switch ($action) {

    case 'config':
        $unis = [];
        foreach (universities() as $k => $u) { $unis[] = ['key' => $k] + $u; }
        out(['ok' => true, 'merchants' => merchants(), 'universities' => $unis, 'start_balance' => START_BALANCE_EGP, 'start_points' => START_POINTS,
             'green' => ['per_cup' => GREEN_POINTS_PER_CUP, 'per_tree' => GREEN_POINTS_PER_TREE, 'governorates' => governorates()]]);

    case 'signup': {
        $username = checkUsername((string) ($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        checkPassword($password, $username);
        $egyptian = !empty($input['egyptian']);
        $nid = null; $passport = null;
        if ($egyptian) { $nid = checkNationalId(trim((string) ($input['national_id'] ?? ''))); }
        else { $passport = checkPassport((string) ($input['passport'] ?? '')); }
        $phone = checkPhone((string) ($input['phone'] ?? ''), $egyptian);
        $uni = (string) ($input['university'] ?? '');
        if (!isset(universities()[$uni])) { fail('Choose your university.', 400, 'university'); }
        $sid = checkStudentId((string) ($input['student_id'] ?? ''));

        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $dupes = [
            ['SELECT 1 FROM users WHERE username_key = ?', [usernameKey($username)], 'That username is taken. Try another one.', 'username'],
            ['SELECT 1 FROM users WHERE phone = ?', [$phone], 'This phone number is already registered.', 'phone'],
            ['SELECT 1 FROM users WHERE university = ? AND student_id = ?', [$uni, $sid], 'This University ID is already registered at this university.', 'student_id'],
        ];
        if ($nid) { $dupes[] = ['SELECT 1 FROM users WHERE national_id = ?', [$nid], 'This National ID is already registered.', 'national_id']; }
        if ($passport) { $dupes[] = ['SELECT 1 FROM users WHERE passport = ?', [$passport], 'This passport number is already registered.', 'passport']; }
        foreach ($dupes as [$sql, $args, $msg, $field]) {
            $q = $pdo->prepare($sql); $q->execute($args);
            if ($q->fetchColumn()) { $pdo->exec('ROLLBACK'); fail($msg, 400, $field); }
        }
        [$pan, $exp, $cvv] = newCard();
        $pdo->prepare('INSERT INTO users (username, username_key, pass_hash, egyptian, national_id, passport, phone, university, student_id, balance, points, card_pan, card_exp, card_cvv, created_at)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$username, usernameKey($username), password_hash($password, PASSWORD_DEFAULT), $egyptian ? 1 : 0, $nid, $passport,
                       $phone, $uni, $sid, START_BALANCE_EGP * 100, START_POINTS, $pan, $exp, $cvv, now()]);
        $uid = (int) $pdo->lastInsertId();
        addTx($uid, 'welcome', START_BALANCE_EGP * 100, START_POINTS, 'Welcome bonus', 'Starter credit and loyalty points');
        $token = newSession($uid);
        $pdo->exec('COMMIT');
        out(['ok' => true, 'token' => $token, 'new' => true] + userPayload($uid));
    }

    case 'login': {
        $username = normUsername((string) ($input['username'] ?? ''));
        $password = (string) ($input['password'] ?? '');
        if ($username === '') { fail('Enter your username.', 400, 'username'); }
        if ($password === '') { fail('Enter your password.', 400, 'password'); }
        $st = db()->prepare('SELECT id, pass_hash FROM users WHERE username_key = ?');
        $st->execute([usernameKey($username)]);
        $row = $st->fetch();
        if (!$row || !password_verify($password, $row['pass_hash'])) {
            usleep(400000); // slow down password guessing
            fail('Username or password is incorrect.', 400, 'password');
        }
        $token = newSession((int) $row['id']);
        out(['ok' => true, 'token' => $token, 'new' => false] + userPayload((int) $row['id']));
    }

    case 'me': {
        $u = currentUser();
        out(['ok' => true] + userPayload((int) $u['id']));
    }

    case 'directory': {
        $u = currentUser();
        $st = db()->prepare('SELECT username, university FROM users WHERE id != ? ORDER BY id DESC LIMIT 100');
        $st->execute([(int) $u['id']]);
        out(['ok' => true, 'people' => $st->fetchAll()]);
    }

    case 'transfer': {
        $u = currentUser();
        $to = normUsername(ltrim((string) ($input['to'] ?? ''), '@'));
        $amount = parseMoney($input['amount'] ?? 0);
        $note = mb_substr(cleanText($input['note'] ?? ''), 0, 80);
        if ($to === '') { fail('Choose who to send to.'); }
        if ($amount > MAX_TRANSFER_EGP * 100) { fail('That amount is over the transfer limit.'); }

        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $st = $pdo->prepare('SELECT * FROM users WHERE username_key = ?');
        $st->execute([usernameKey($to)]);
        $rcv = $st->fetch();
        if (!$rcv) { $pdo->exec('ROLLBACK'); fail('No student found with that username.'); }
        if ((int) $rcv['id'] === (int) $u['id']) { $pdo->exec('ROLLBACK'); fail('You cannot send money to yourself.'); }
        $me = $pdo->prepare('SELECT balance FROM users WHERE id = ?');
        $me->execute([(int) $u['id']]);
        if ((int) $me->fetchColumn() < $amount) { $pdo->exec('ROLLBACK'); fail('Not enough balance.'); }

        $pdo->prepare('UPDATE users SET balance = balance - ? WHERE id = ?')->execute([$amount, (int) $u['id']]);
        $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')->execute([$amount, (int) $rcv['id']]);
        addTx((int) $u['id'], 'sent', -$amount, 0, 'Sent to ' . $rcv['username'], $note);
        addTx((int) $rcv['id'], 'received', $amount, 0, 'Received from ' . $u['username'], $note);
        $pdo->exec('COMMIT');
        out(['ok' => true, 'to' => $rcv['username']] + userPayload((int) $u['id']));
    }

    case 'topup': {
        $u = currentUser();
        $method = (string) ($input['method'] ?? '');
        $methods = ['instapay' => 'InstaPay', 'fawry' => 'Fawry'];
        $mk = strtolower($method);
        if (!isset($methods[$mk])) { fail('Choose InstaPay or Fawry.'); }
        $amount = parseMoney($input['amount'] ?? 0);
        if ($amount > MAX_TRANSFER_EGP * 100) { fail('That amount is over the top-up limit.'); }

        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')->execute([$amount, (int) $u['id']]);
        addTx((int) $u['id'], 'topup', $amount, 0, 'Top-up via ' . $methods[$mk], '');
        $pdo->exec('COMMIT');
        out(['ok' => true, 'method' => $methods[$mk], 'amount' => $amount] + userPayload((int) $u['id']));
    }

    case 'pay': {
        $u = currentUser();
        $mk = (string) ($input['merchant'] ?? '');
        $all = merchants();
        if (!isset($all[$mk])) { fail('Unknown merchant.'); }
        $m = $all[$mk];
        $bill = parseMoney($input['amount'] ?? 0);
        if ($bill > 50000 * 100) { fail('That bill is over the demo limit.'); }
        $discount = (int) round($bill * $m['discount'] / 100);
        $charged = $bill - $discount;
        $earned = intdiv($charged, 100) * POINTS_PER_EGP;
        $green = !empty($input['own_cup']) ? GREEN_POINTS_PER_CUP : 0;

        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $me = $pdo->prepare('SELECT balance FROM users WHERE id = ?');
        $me->execute([(int) $u['id']]);
        if ((int) $me->fetchColumn() < $charged) { $pdo->exec('ROLLBACK'); fail('Not enough balance.'); }
        $pdo->prepare('UPDATE users SET balance = balance - ?, points = points + ?, green_points = green_points + ? WHERE id = ?')->execute([$charged, $earned, $green, (int) $u['id']]);
        $detail = sprintf('Bill %s EGP, student discount %d%% (-%s EGP)', number_format($bill / 100, 2), $m['discount'], number_format($discount / 100, 2));
        if ($green > 0) { $detail .= sprintf(', own cup (+%d green points)', $green); }
        addTx((int) $u['id'], 'purchase', -$charged, $earned, 'Paid at ' . $m['name'], $detail);
        $pdo->exec('COMMIT');
        out(['ok' => true, 'receipt' => [
            'merchant' => $m['name'], 'bill' => $bill, 'discount_pct' => $m['discount'],
            'discount' => $discount, 'charged' => $charged, 'points' => $earned, 'green' => $green,
        ]] + userPayload((int) $u['id']));
    }

    case 'redeem': {
        $u = currentUser();
        $v = findVoucher((string) ($input['voucher_id'] ?? ''), (string) $u['university']);
        if (!$v) { fail('This voucher is not available for your university.'); }
        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $me = $pdo->prepare('SELECT points FROM users WHERE id = ?');
        $me->execute([(int) $u['id']]);
        if ((int) $me->fetchColumn() < $v['cost']) { $pdo->exec('ROLLBACK'); fail('Not enough points for this voucher.'); }
        $code = strtoupper(substr($v['merchant'], 0, 3)) . '-' . strtoupper(bin2hex(random_bytes(3)));
        $pdo->prepare('UPDATE users SET points = points - ? WHERE id = ?')->execute([$v['cost'], (int) $u['id']]);
        $pdo->prepare('INSERT INTO vouchers (user_id, voucher_key, merchant, title, cost, exclusive, code, created_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([(int) $u['id'], $v['id'], $v['merchant'], $v['title'], $v['cost'], $v['exclusive'] ? 1 : 0, $code, now()]);
        addTx((int) $u['id'], 'redeem', 0, -$v['cost'], ($v['exclusive'] ? 'Exclusive voucher: ' : 'Voucher: ') . $v['merchant_name'], $v['title']);
        $pdo->exec('COMMIT');
        out(['ok' => true, 'code' => $code] + userPayload((int) $u['id']));
    }

    case 'plant_tree': {
        $u = currentUser();
        $gov = (string) ($input['governorate'] ?? '');
        if (!in_array($gov, governorates(), true)) { fail('Choose a governorate.'); }
        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $me = $pdo->prepare('SELECT green_points FROM users WHERE id = ?');
        $me->execute([(int) $u['id']]);
        if ((int) $me->fetchColumn() < GREEN_POINTS_PER_TREE) { $pdo->exec('ROLLBACK'); fail('Not enough green points to plant a tree.'); }
        $pdo->prepare('UPDATE users SET green_points = green_points - ? WHERE id = ?')->execute([GREEN_POINTS_PER_TREE, (int) $u['id']]);
        $pdo->prepare('INSERT INTO trees (user_id, governorate, cost, created_at) VALUES (?,?,?,?)')->execute([(int) $u['id'], $gov, GREEN_POINTS_PER_TREE, now()]);
        addTx((int) $u['id'], 'tree', 0, 0, 'Tree planted in ' . $gov, sprintf('%d green points', GREEN_POINTS_PER_TREE));
        $pdo->exec('COMMIT');
        out(['ok' => true, 'governorate' => $gov] + userPayload((int) $u['id']));
    }

    case 'use_voucher': {
        $u = currentUser();
        $id = (int) ($input['id'] ?? 0);
        $st = db()->prepare('UPDATE vouchers SET used = 1 WHERE id = ? AND user_id = ? AND used = 0');
        $st->execute([$id, (int) $u['id']]);
        if ($st->rowCount() === 0) { fail('Voucher not found or already used.'); }
        out(['ok' => true] + userPayload((int) $u['id']));
    }

    case 'delete_account': {
        $u = currentUser();
        if (!password_verify((string) ($input['password'] ?? ''), $u['pass_hash'])) {
            usleep(400000);
            fail('Password is incorrect.');
        }
        $pdo = db();
        $pdo->exec('BEGIN IMMEDIATE');
        $uid = (int) $u['id'];
        $pdo->prepare('DELETE FROM sessions WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM vouchers WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM transactions WHERE user_id = ?')->execute([$uid]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        $pdo->exec('COMMIT');
        out(['ok' => true]);
    }

    case 'logout': {
        $token = $_SERVER['HTTP_X_TOKEN'] ?? '';
        if (preg_match('/^[a-f0-9]{64}$/', $token)) {
            db()->prepare('DELETE FROM sessions WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        }
        out(['ok' => true]);
    }

    default:
        fail('Unknown action.', 404);
    }
} catch (Throwable $e) {
    try { db()->exec('ROLLBACK'); } catch (Throwable $ignored) { /* no open transaction */ }
    error_log('StudentPay error: ' . $e->getMessage());
    fail('Something went wrong on the server. Please try again.', 500);
}
