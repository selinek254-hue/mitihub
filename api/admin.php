<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();
$me = require_admin();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'users':
        if ($method === 'GET') {
            $stmt = $pdo->query("SELECT id, email, phone, role, name, status, created_at FROM users ORDER BY created_at DESC LIMIT 500");
            json_ok($stmt->fetchAll());
        } elseif ($method === 'POST') {
            $body = json_body();
            $email = strtolower(sanitize_string($body['email'] ?? ''));
            $name = sanitize_string($body['name'] ?? '');
            $role = sanitize_string($body['role'] ?? 'admin');
            $password = (string)($body['password'] ?? '');
            if (!in_array($role, ['admin','sponsor','school'], true)) json_fail('Invalid role', 422);
            if (!$email || !$name || !$password) json_fail('Missing fields', 422);
            $stmt = $pdo->prepare('INSERT INTO users(email, password_hash, role, name, status) VALUES(:email, :hash, :role, :name, :status)');
            $stmt->execute(['email' => $email, 'hash' => hash_password($password), 'role' => $role, 'name' => $name, 'status' => 'approved']);
            json_ok(['message' => 'User created']);
        } elseif ($method === 'PATCH') {
            $body = json_body();
            $id = (int)($body['id'] ?? 0);
            if (!$id) json_fail('id required', 422);
            $fields = [];
            $params = ['id' => $id];
            foreach (['email','phone','name','role','status'] as $f) {
                if (isset($body[$f])) {
                    $fields[] = "$f = :$f";
                    $params[$f] = sanitize_string((string)$body[$f]);
                }
            }
            if (isset($body['password'])) {
                $fields[] = 'password_hash = :hash';
                $params['hash'] = hash_password((string)$body['password']);
            }
            if (!$fields) json_fail('No changes', 422);
            $sql = 'UPDATE users SET ' . implode(', ', $fields) . ' WHERE id = :id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            json_ok(['message' => 'Updated']);
        } elseif ($method === 'DELETE') {
            parse_str($_SERVER['QUERY_STRING'] ?? '', $q);
            $id = (int)($q['id'] ?? 0);
            if (!$id) json_fail('id required', 422);
            $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
            json_ok(['message' => 'Deleted']);
        }
        break;

    case 'approve':
        require_method(['POST']);
        $body = json_body();
        $id = (int)($body['id'] ?? 0);
        $status = sanitize_string($body['status'] ?? 'approved');
        if (!$id || !in_array($status, ['approved','rejected'], true)) json_fail('Invalid data', 422);
        $pdo->prepare("UPDATE users SET status = :s WHERE id = :id")->execute(['s' => $status, 'id' => $id]);
        json_ok(['message' => 'Status updated']);

    case 'species':
        if ($method === 'GET') {
            $stmt = $pdo->query('SELECT * FROM species ORDER BY common_name');
            json_ok($stmt->fetchAll());
        }
        if ($method === 'POST') {
            $body = json_body();
            $pdo->prepare('INSERT INTO species(common_name, scientific_name, soil, light, climate, watering_schedule, independence_days) VALUES (:c,:s,:soil,:light,:climate,:ws,:ind)')->execute([
                'c' => sanitize_string($body['common_name'] ?? ''),
                's' => sanitize_string($body['scientific_name'] ?? ''),
                'soil' => (string)($body['soil'] ?? ''),
                'light' => (string)($body['light'] ?? ''),
                'climate' => (string)($body['climate'] ?? ''),
                'ws' => (string)($body['watering_schedule'] ?? ''),
                'ind' => isset($body['independence_days']) ? (int)$body['independence_days'] : null,
            ]);
            json_ok(['message' => 'Species added']);
        }
        if ($method === 'PATCH') {
            $b = json_body();
            $id = (int)($b['id'] ?? 0);
            if (!$id) json_fail('id required', 422);
            $fields = [];
            $params = ['id' => $id];
            foreach (['common_name','scientific_name','soil','light','climate','watering_schedule'] as $f) {
                if (array_key_exists($f, $b)) { $fields[] = "$f = :$f"; $params[$f] = (string)$b[$f]; }
            }
            if (array_key_exists('independence_days', $b)) { $fields[] = 'independence_days = :ind'; $params['ind'] = $b['independence_days'] !== null ? (int)$b['independence_days'] : null; }
            if (!$fields) json_fail('No changes', 422);
            $sql = 'UPDATE species SET ' . implode(', ', $fields) . ' WHERE id = :id';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            json_ok(['message' => 'Updated']);
        }
        if ($method === 'DELETE') {
            parse_str($_SERVER['QUERY_STRING'] ?? '', $q);
            $id = (int)($q['id'] ?? 0);
            if ($id) $pdo->prepare('DELETE FROM species WHERE id = :id')->execute(['id' => $id]);
            json_ok(['message' => 'Deleted']);
        }
        break;

    case 'badges':
        if ($method === 'GET') {
            $stmt = $pdo->query('SELECT * FROM badges ORDER BY created_at DESC');
            json_ok($stmt->fetchAll());
        }
        if ($method === 'POST') {
            $b = json_body();
            $pdo->prepare('INSERT INTO badges(code, name, description) VALUES (:code,:name,:desc)')->execute([
                'code' => sanitize_string($b['code'] ?? ''),
                'name' => sanitize_string($b['name'] ?? ''),
                'desc' => sanitize_string($b['description'] ?? ''),
            ]);
            json_ok(['message' => 'Badge created']);
        }
        if ($method === 'DELETE') {
            parse_str($_SERVER['QUERY_STRING'] ?? '', $q);
            $id = (int)($q['id'] ?? 0);
            if ($id) $pdo->prepare('DELETE FROM badges WHERE id = :id')->execute(['id' => $id]);
            json_ok(['message' => 'Deleted']);
        }
        break;

    case 'announcements':
        if ($method === 'GET') {
            $stmt = $pdo->query('SELECT a.*, u.name as author FROM announcements a JOIN users u ON u.id = a.created_by ORDER BY a.created_at DESC');
            json_ok($stmt->fetchAll());
        }
        if ($method === 'POST') {
            $b = json_body();
            $pdo->prepare('INSERT INTO announcements(title, body, created_by) VALUES (:t,:b,:u)')->execute([
                't' => sanitize_string($b['title'] ?? ''),
                'b' => (string)($b['body'] ?? ''),
                'u' => $me['sub'],
            ]);
            json_ok(['message' => 'Announcement posted']);
        }
        if ($method === 'DELETE') {
            parse_str($_SERVER['QUERY_STRING'] ?? '', $q);
            $id = (int)($q['id'] ?? 0);
            if ($id) $pdo->prepare('DELETE FROM announcements WHERE id = :id')->execute(['id' => $id]);
            json_ok(['message' => 'Deleted']);
        }
        break;

    case 'plans':
        if ($method === 'GET') {
            $stmt = $pdo->query('SELECT * FROM plans ORDER BY price_cents ASC');
            json_ok($stmt->fetchAll());
        }
        if ($method === 'POST') {
            $b = json_body();
            $name = sanitize_string($b['name'] ?? '');
            if (!$name) json_fail('name required', 422);
            $desc = (string)($b['description'] ?? '');
            $price = (int)($b['price_cents'] ?? 0);
            $currency = strtoupper(sanitize_string($b['currency'] ?? 'USD'));
            $period = sanitize_string($b['period'] ?? 'monthly');
            if (!in_array($period, ['monthly','yearly'], true)) json_fail('invalid period', 422);
            $trial = max(0, (int)($b['trial_days'] ?? 0));
            $applies = sanitize_string($b['applies_to'] ?? 'both');
            if (!in_array($applies, ['sponsor','school','both'], true)) json_fail('invalid applies_to', 422);
            $features = isset($b['features']) ? json_encode($b['features']) : null;
            $pdo->prepare('INSERT INTO plans(name, description, price_cents, currency, period, trial_days, applies_to, features) VALUES (:n,:d,:p,:c,:per,:t,:a,:f)')->execute([
                'n' => $name, 'd' => $desc, 'p' => $price, 'c' => $currency, 'per' => $period, 't' => $trial, 'a' => $applies, 'f' => $features
            ]);
            json_ok(['message' => 'Plan created']);
        }
        if ($method === 'PATCH') {
            $b = json_body(); $id = (int)($b['id'] ?? 0); if (!$id) json_fail('id required', 422);
            $fields=[]; $params=['id'=>$id];
            foreach(['name','description','currency','period','applies_to'] as $f){ if(array_key_exists($f,$b)){ $fields[] = "$f = :$f"; $params[$f] = (string)$b[$f]; } }
            if (array_key_exists('price_cents',$b)) { $fields[] = 'price_cents = :price_cents'; $params['price_cents'] = (int)$b['price_cents']; }
            if (array_key_exists('trial_days',$b)) { $fields[] = 'trial_days = :trial_days'; $params['trial_days'] = (int)$b['trial_days']; }
            if (array_key_exists('features',$b)) { $fields[] = 'features = :features'; $params['features'] = $b['features'] !== null ? json_encode($b['features']) : null; }
            if (!$fields) json_fail('No changes', 422);
            $sql = 'UPDATE plans SET ' . implode(', ', $fields) . ' WHERE id = :id';
            $pdo->prepare($sql)->execute($params);
            json_ok(['message' => 'Updated']);
        }
        if ($method === 'DELETE') {
            parse_str($_SERVER['QUERY_STRING'] ?? '', $q); $id = (int)($q['id'] ?? 0);
            if (!$id) json_fail('id required', 422);
            try {
                $pdo->prepare('DELETE FROM plans WHERE id = :id')->execute(['id'=>$id]);
                json_ok(['message' => 'Deleted']);
            } catch (Throwable $e) {
                json_fail('Cannot delete plan in use', 409);
            }
        }
        break;

    case 'subscriptions':
        if ($method === 'GET') {
            $status = isset($_GET['status']) ? sanitize_string($_GET['status']) : null;
            $sql = "SELECT s.*, u.name as user_name, u.role as user_role, p.name as plan_name, p.period, p.currency FROM subscriptions s JOIN users u ON u.id = s.user_id JOIN plans p ON p.id = s.plan_id";
            $params = [];
            if ($status) { $sql .= ' WHERE s.status = :st'; $params['st'] = $status; }
            $sql .= ' ORDER BY s.started_at DESC LIMIT 1000';
            $stmt = $pdo->prepare($sql); $stmt->execute($params);
            if (($_GET['format'] ?? '') === 'csv') {
                header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="subscriptions.csv"');
                $rows = $stmt->fetchAll();
                $out = fopen('php://output', 'w');
                if ($rows) { fputcsv($out, array_keys($rows[0])); }
                foreach ($rows as $row) { fputcsv($out, $row); }
                exit;
            }
            json_ok($stmt->fetchAll());
        }
        if ($method === 'PATCH') {
            $b = json_body(); $id = (int)($b['id'] ?? 0); if (!$id) json_fail('id required', 422);
            $act = sanitize_string($b['action'] ?? '');
            $st = $pdo->prepare('SELECT * FROM subscriptions WHERE id = :id'); $st->execute(['id'=>$id]); $sub = $st->fetch();
            if (!$sub) json_fail('Not found', 404);
            if ($act === 'cancel') {
                $pdo->prepare("UPDATE subscriptions SET status = 'canceled', canceled_at = NOW() WHERE id = :id")->execute(['id'=>$id]);
                json_ok(['message' => 'Canceled']);
            } elseif ($act === 'approve' || $act === 'activate') {
                $p = $pdo->prepare('SELECT * FROM plans WHERE id = :pid'); $p->execute(['pid'=>$sub['plan_id']]); $plan = $p->fetch();
                if (!$plan) json_fail('Plan not found', 404);
                $pdo->prepare("UPDATE subscriptions SET status = 'active', trial_end = NULL, current_period_end = DATE_ADD(NOW(), INTERVAL 1 " . ($plan['period'] === 'yearly' ? 'YEAR' : 'MONTH') . ") WHERE id = :id")->execute(['id'=>$id]);
                json_ok(['message' => 'Activated']);
            } elseif ($act === 'change-plan') {
                $newPlanId = (int)($b['plan_id'] ?? 0); if (!$newPlanId) json_fail('plan_id required', 422);
                $planStmt = $pdo->prepare('SELECT * FROM plans WHERE id = :id'); $planStmt->execute(['id'=>$newPlanId]); $plan = $planStmt->fetch();
                if (!$plan) json_fail('Plan not found', 404);
                $pdo->prepare('UPDATE subscriptions SET plan_id = :pid WHERE id = :id')->execute(['pid'=>$newPlanId, 'id'=>$id]);
                json_ok(['message' => 'Plan changed']);
            } else {
                if (isset($b['status'])) {
                    $status = sanitize_string($b['status']);
                    if (!in_array($status, ['trialing','active','canceled','past_due'], true)) json_fail('invalid status', 422);
                    $pdo->prepare('UPDATE subscriptions SET status = :s WHERE id = :id')->execute(['s'=>$status, 'id'=>$id]);
                    json_ok(['message' => 'Status updated']);
                }
                json_fail('No action', 422);
            }
        }
        break;

    case 'trees':
        if ($method === 'GET') {
            $sql = "SELECT t.*, u.name as owner_name, u.role as owner_role, s.common_name as species_name FROM trees t JOIN users u ON u.id = t.owner_user_id LEFT JOIN species s ON s.id = t.species_id ORDER BY t.created_at DESC LIMIT 2000";
            $stmt = $pdo->query($sql);
            if (($_GET['format'] ?? '') === 'csv') {
                header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename=\"trees.csv\"');
                $rows = $stmt->fetchAll();
                $out = fopen('php://output', 'w');
                if ($rows) { fputcsv($out, array_keys($rows[0])); }
                foreach ($rows as $row) { fputcsv($out, $row); }
                exit;
            }
            json_ok($stmt->fetchAll());
        }
        if ($method === 'PATCH') {
            $b = json_body(); $id = (int)($b['id'] ?? 0); if (!$id) json_fail('id required', 422);
            $fields=[]; $params=['id'=>$id];
            foreach(['species_id','planted_date','health_status','watering_schedule','growth_soil','growth_light','growth_climate','independence_days'] as $f){
                if(array_key_exists($f,$b)){ $fields[] = "$f = :$f"; $params[$f] = $f==='species_id' || $f==='independence_days' ? ($b[$f] !== null ? (int)$b[$f] : null) : (string)$b[$f]; }
            }
            if (!$fields) json_fail('No changes', 422);
            $pdo->prepare('UPDATE trees SET ' . implode(', ', $fields) . ' WHERE id = :id')->execute($params);
            json_ok(['message' => 'Updated']);
        }
        break;

    case 'reports':
        require_method(['GET']);
        $counts = [];
        $counts['subscriptions_total'] = (int)$pdo->query("SELECT COUNT(*) FROM subscriptions")->fetchColumn();
        $counts['subscriptions_active'] = (int)$pdo->query("SELECT COUNT(*) FROM subscriptions WHERE status = 'active'")->fetchColumn();
        $counts['subscriptions_inactive'] = $counts['subscriptions_total'] - $counts['subscriptions_active'];
        $counts['trees_total'] = (int)$pdo->query("SELECT COUNT(*) FROM trees")->fetchColumn();
        $species = $pdo->query("SELECT s.common_name, COUNT(t.id) as count FROM trees t LEFT JOIN species s ON s.id = t.species_id GROUP BY s.common_name ORDER BY count DESC")->fetchAll();
        $health = $pdo->query("SELECT COALESCE(health_status,'unknown') as health, COUNT(*) as count FROM trees GROUP BY health ORDER BY count DESC")->fetchAll();
        json_ok(['counts' => $counts, 'species_distribution' => $species, 'health_stats' => $health]);

    default:
        json_fail('Unknown action', 404);
}
