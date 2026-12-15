<?php
require __DIR__ . '/db.php';
const EC = ['Food', 'Transport', 'Education', 'Shopping', 'Bills', 'Entertainment'];
const IC = ['Salary', 'Freelancing', 'Business', 'Other'];
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$a = $_GET['a'] ?? '';
$uid = $_SESSION['uid'] ?? null;
$g = fn($k, $d = '') => $in[$k] ?? $d;

function validDate($d) { $x = DateTime::createFromFormat('Y-m-d', (string)$d); return $x && $x->format('Y-m-d') === $d; }
function money($v) { return max(0, min(9000000000, round((float)$v, 2))); }

// Everything the frontend needs for one user.
function bundle($id) {
    $u = q('SELECT id,name,email,country,currency cur FROM users WHERE id=?', [$id])->fetch(); $u['id'] = (int)$u['id'];
    $tx = array_map(fn($t) => ['id' => (int)$t['id'], 'uid' => $id, 'type' => $t['type'], 'cat' => $t['category'], 'amt' => (float)$t['amount'], 'desc' => $t['description'], 'date' => $t['tx_date']],
        q('SELECT * FROM transactions WHERE user_id=? ORDER BY tx_date DESC,id DESC', [$id])->fetchAll());
    $b = array_map(fn($r) => ['uid' => $id, 'cat' => $r['category'], 'amt' => (float)$r['amount']], q('SELECT category,amount FROM budgets WHERE user_id=?', [$id])->fetchAll());
    $go = array_map(fn($r) => ['id' => (int)$r['id'], 'uid' => $id, 'name' => $r['name'], 'target' => (float)$r['target'], 'cur' => (float)$r['saved'], 'date' => $r['target_date']],
        q('SELECT * FROM goals WHERE user_id=? ORDER BY id', [$id])->fetchAll());
    return ['user' => $u, 'tx' => $tx, 'budgets' => $b, 'goals' => $go];
}

// ---------- Authentication ----------
if ($a === 'register') {
    $name = trim($g('name')); $email = strtolower(trim($g('email'))); $pw = (string)$g('pw');
    $country = substr(trim($g('country', 'Sri Lanka')), 0, 60); $cur = strtoupper(trim($g('cur', 'LKR')));
    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pw) < 6 || !preg_match('/^[A-Z]{3}$/', $cur)) out(['error' => 'Enter your name, a valid email and a password of 6+ characters.']);
    if (q('SELECT id FROM users WHERE email=?', [$email])->fetch()) out(['error' => 'That email is already registered.']);
    q('INSERT INTO users(name,email,pass_hash,country,currency) VALUES(?,?,?,?,?)', [substr($name, 0, 80), $email, password_hash($pw, PASSWORD_DEFAULT), $country, $cur]);
    $id = (int)$pdo->lastInsertId(); session_regenerate_id(true); $_SESSION['uid'] = $id;
    out(bundle($id));
}
if ($a === 'login') {
    $u = q('SELECT id,pass_hash FROM users WHERE email=?', [strtolower(trim($g('email')))])->fetch();
    if (!$u || !password_verify((string)$g('pw'), $u['pass_hash'])) out(['error' => 'Incorrect email or password']);
    session_regenerate_id(true); $_SESSION['uid'] = (int)$u['id'];
    out(bundle((int)$u['id']));
}
if ($a === 'me') out($uid ? bundle($uid) : ['user' => null]);
if ($a === 'logout') { session_destroy(); out(['ok' => 1]); }
if (!$uid) { http_response_code(401); out(['error' => 'Please sign in.']); }

// ---------- Reports (aggregated with SQL) ----------
if ($a === 'report') {
    $byCat = [];
    foreach (q("SELECT category c,SUM(amount) s FROM transactions WHERE user_id=? AND type='expense' AND DATE_FORMAT(tx_date,'%Y-%m')=DATE_FORMAT(CURDATE(),'%Y-%m') GROUP BY category", [$uid])->fetchAll() as $r) $byCat[$r['c']] = (float)$r['s'];
    $months = []; for ($k = 3; $k >= 0; $k--) $months[] = (new DateTime('first day of this month'))->modify("-$k month")->format('Y-m');
    $inc = array_fill(0, 4, 0); $exp = array_fill(0, 4, 0);
    foreach (q("SELECT DATE_FORMAT(tx_date,'%Y-%m') m,type,SUM(amount) s FROM transactions WHERE user_id=? AND tx_date>=DATE_FORMAT(DATE_SUB(CURDATE(),INTERVAL 3 MONTH),'%Y-%m-01') GROUP BY m,type", [$uid])->fetchAll() as $r) {
        $i = array_search($r['m'], $months); if ($i === false) continue;
        if ($r['type'] === 'income') $inc[$i] = (float)$r['s']; else $exp[$i] = (float)$r['s'];
    }
    $wk = array_fill(0, 6, 0);
    foreach (q("SELECT FLOOR(DATEDIFF(CURDATE(),tx_date)/7) w,SUM(amount) s FROM transactions WHERE user_id=? AND type='expense' AND tx_date BETWEEN DATE_SUB(CURDATE(),INTERVAL 41 DAY) AND CURDATE() GROUP BY w", [$uid])->fetchAll() as $r) $wk[(int)$r['w']] = (float)$r['s'];
    out(['byCat' => (object)$byCat, 'months' => $months, 'income' => $inc, 'expense' => $exp, 'weekly' => $wk]);
}
if ($a === 'export_csv') {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="cashflow-transactions.csv"');
    $f = fopen('php://output', 'w'); fputcsv($f, ['Date', 'Type', 'Category', 'Description', 'Amount'], ',', '"', '\\');
    foreach (q('SELECT tx_date,type,category,description,amount FROM transactions WHERE user_id=? ORDER BY tx_date DESC,id DESC', [$uid])->fetchAll() as $r) {
        if (preg_match('/^[=+\-@]/', (string)$r['description'])) $r['description'] = "'" . $r['description']; // stop spreadsheet formula injection
        fputcsv($f, [$r['tx_date'], $r['type'], $r['category'], $r['description'], $r['amount']], ',', '"', '\\');
    }
    exit;
}

// ---------- CRUD (always limited to the signed-in user) ----------
switch ($a) {
    case 'tx_save':
        $type = $g('type'); $cat = $g('cat'); $amt = money($g('amt')); $date = $g('date'); $desc = substr(trim((string)$g('desc')), 0, 200);
        if (!in_array($type, ['income', 'expense'], true) || !in_array($cat, $type === 'income' ? IC : EC, true)) out(['error' => 'Invalid category.']);
        if ($amt <= 0) out(['error' => 'Enter an amount greater than 0.']);
        if (!validDate($date)) out(['error' => 'Invalid date.']);
        if ($g('id')) q('UPDATE transactions SET category=?,amount=?,description=?,tx_date=? WHERE id=? AND user_id=? AND type=?', [$cat, $amt, $desc, $date, (int)$g('id'), $uid, $type]);
        else q('INSERT INTO transactions(user_id,type,category,amount,description,tx_date) VALUES(?,?,?,?,?,?)', [$uid, $type, $cat, $amt, $desc, $date]);
        break;
    case 'tx_del': q('DELETE FROM transactions WHERE id=? AND user_id=?', [(int)$g('id'), $uid]); break;
    case 'budget_set':
        if (!in_array($g('cat'), EC, true)) out(['error' => 'Invalid category.']);
        q('INSERT INTO budgets(user_id,category,amount) VALUES(?,?,?) ON DUPLICATE KEY UPDATE amount=VALUES(amount)', [$uid, $g('cat'), money($g('amt'))]); break;
    case 'goal_add':
        if (trim((string)$g('name')) === '' || money($g('target')) <= 0 || !validDate($g('date'))) out(['error' => 'Enter a goal name, target amount and date.']);
        q('INSERT INTO goals(user_id,name,target,saved,target_date) VALUES(?,?,?,?,?)', [$uid, substr(trim($g('name')), 0, 80), money($g('target')), money($g('cur', 0)), $g('date')]); break;
    case 'goal_funds': q('UPDATE goals SET saved=saved+? WHERE id=? AND user_id=?', [money($g('amt')), (int)$g('id'), $uid]); break;
    case 'goal_del': q('DELETE FROM goals WHERE id=? AND user_id=?', [(int)$g('id'), $uid]); break;
    case 'profile_update':
        $email = strtolower(trim($g('email'))); $cur = strtoupper(trim($g('cur')));
        if (trim($g('name')) === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[A-Z]{3}$/', $cur)) out(['error' => 'Enter a valid name, email and currency.']);
        if (q('SELECT id FROM users WHERE email=? AND id<>?', [$email, $uid])->fetch()) out(['error' => 'That email is already registered.']);
        q('UPDATE users SET name=?,email=?,country=?,currency=? WHERE id=?', [substr(trim($g('name')), 0, 80), $email, substr(trim($g('country')), 0, 60), $cur, $uid]); break;
    case 'password_change':
        $h = q('SELECT pass_hash FROM users WHERE id=?', [$uid])->fetchColumn();
        if (!password_verify((string)$g('cp'), $h)) out(['error' => 'Current password is incorrect']);
        if (strlen((string)$g('np')) < 6) out(['error' => 'Use a password with 6+ characters']);
        if ($g('np') === $g('cp')) out(['error' => 'Choose a different password']);
        q('UPDATE users SET pass_hash=? WHERE id=?', [password_hash((string)$g('np'), PASSWORD_DEFAULT), $uid]); break;
    default: http_response_code(404); out(['error' => 'Unknown action.']);
}
out(bundle($uid));
