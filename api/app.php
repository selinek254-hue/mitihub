<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'me':
        $user = require_auth();
        $stmt = $pdo->prepare('SELECT id, email, phone, role, name, status, locale FROM users WHERE id = :id');
        $stmt->execute(['id' => $user['sub']]);
        json_ok($stmt->fetch());

    case 'adopt': // sponsor creates adoption
        require_method(['POST']);
        $user = require_auth(['sponsor']);
        $b = json_body();
        $school_id = isset($b['school_id']) ? (int)$b['school_id'] : null;
        $species_id = isset($b['species_id']) ? (int)$b['species_id'] : null;
        $count = max(1, (int)($b['trees_count'] ?? 1));
        $pdo->prepare('INSERT INTO adoptions(sponsor_id, school_id, species_id, trees_count) VALUES (:s,:sc,:sp,:c)')->execute([
            's' => $user['sub'],
            'sc' => $school_id,
            'sp' => $species_id,
            'c' => $count,
        ]);
        json_ok(['message' => 'Adoption created']);

    case 'my-adoptions':
        $user = require_auth(['sponsor']);
        $stmt = $pdo->prepare('SELECT a.*, s.common_name, u.name as school_name FROM adoptions a 
            LEFT JOIN species s ON s.id = a.species_id
            LEFT JOIN users u ON u.id = a.school_id
            WHERE a.sponsor_id = :id ORDER BY a.adopted_at DESC');
        $stmt->execute(['id' => $user['sub']]);
        json_ok($stmt->fetchAll());

    case 'submit-log':
        require_method(['POST']);
        $user = require_auth(['school']);
        $b = json_body();
        $pdo->prepare('INSERT INTO monitoring_logs(school_id, adoption_id, height_cm, health, notes, offline_guid) VALUES (:sid,:aid,:h,:hl,:n,:g)')->execute([
            'sid' => $user['sub'],
            'aid' => isset($b['adoption_id']) ? (int)$b['adoption_id'] : null,
            'h' => isset($b['height_cm']) ? (float)$b['height_cm'] : null,
            'hl' => sanitize_string($b['health'] ?? ''),
            'n' => (string)($b['notes'] ?? ''),
            'g' => sanitize_string($b['offline_guid'] ?? ''),
        ]);
        json_ok(['message' => 'Log saved']);

    case 'my-logs':
        $user = require_auth(['school']);
        $stmt = $pdo->prepare('SELECT l.*, a.trees_count, s.common_name FROM monitoring_logs l 
            LEFT JOIN adoptions a ON a.id = l.adoption_id
            LEFT JOIN species s ON s.id = a.species_id
            WHERE l.school_id = :id ORDER BY l.logged_at DESC');
        $stmt->execute(['id' => $user['sub']]);
        json_ok($stmt->fetchAll());

    case 'leaderboard':
        // top schools by logs count, top sponsors by trees adopted
        $type = $_GET['type'] ?? 'schools';
        if ($type === 'schools') {
            $stmt = $pdo->query("SELECT u.id, u.name, COUNT(l.id) as logs FROM users u JOIN monitoring_logs l ON l.school_id = u.id WHERE u.role = 'school' GROUP BY u.id ORDER BY logs DESC LIMIT 10");
            json_ok($stmt->fetchAll());
        } else {
            $stmt = $pdo->query("SELECT u.id, u.name, SUM(a.trees_count) as trees FROM users u JOIN adoptions a ON a.sponsor_id = u.id WHERE u.role = 'sponsor' GROUP BY u.id ORDER BY trees DESC LIMIT 10");
            json_ok($stmt->fetchAll());
        }

    case 'plans': // list available plans (role-aware)
        $u = require_auth(['sponsor','school']);
        $role = $u['role'];
        $stmt = $pdo->prepare("SELECT * FROM plans WHERE applies_to IN ('both', :role) ORDER BY price_cents ASC");
        $stmt->execute(['role' => $role]);
        json_ok($stmt->fetchAll());

    case 'subscribe': // start subscription with optional trial
        require_method(['POST']);
        $u = require_auth(['sponsor','school']);
        $b = json_body();
        $plan_id = (int)($b['plan_id'] ?? 0);
        if (!$plan_id) json_fail('plan_id required', 422);
        $p = $pdo->prepare('SELECT * FROM plans WHERE id = :id'); $p->execute(['id'=>$plan_id]); $plan = $p->fetch();
        if (!$plan) json_fail('Plan not found', 404);
        if (!in_array($plan['applies_to'], ['both',$u['role']], true)) json_fail('Plan not available for this role', 422);
        // end any existing active/trialing subs
        $pdo->prepare("UPDATE subscriptions SET status = 'canceled', canceled_at = NOW() WHERE user_id = :uid AND status IN ('trialing','active','past_due')")->execute(['uid'=>$u['sub']]);
        $trialEnd = null; if ((int)$plan['trial_days'] > 0) { $trialEnd = (new DateTime("+".(int)$plan['trial_days']." days"))->format('Y-m-d H:i:s'); }
        $stmt = $pdo->prepare('INSERT INTO subscriptions(user_id, plan_id, status, trial_end, current_period_end) VALUES (:u,:p,:s,:t,:e)');
        $status = $trialEnd ? 'trialing' : 'active';
        $periodEnd = !$trialEnd ? (new DateTime($plan['period']==='yearly'? '+1 year' : '+1 month'))->format('Y-m-d H:i:s') : null;
        $stmt->execute(['u'=>$u['sub'], 'p'=>$plan_id, 's'=>$status, 't'=>$trialEnd, 'e'=>$periodEnd]);
        json_ok(['message' => 'Subscribed', 'status' => $status]);

    case 'my-subscription':
        $u = require_auth(['sponsor','school']);
        $st = $pdo->prepare('SELECT s.*, p.name as plan_name, p.price_cents, p.currency, p.period, p.trial_days FROM subscriptions s JOIN plans p ON p.id = s.plan_id WHERE s.user_id = :id ORDER BY s.started_at DESC LIMIT 1');
        $st->execute(['id'=>$u['sub']]);
        json_ok($st->fetch() ?: null);

    case 'add-tree':
        require_method(['POST']);
        $u = require_auth(['sponsor','school']);
        $b = json_body();
        $species_id = isset($b['species_id']) ? (int)$b['species_id'] : null;
        $planted = isset($b['planted_date']) ? sanitize_string($b['planted_date']) : null;
        $health = sanitize_string($b['health_status'] ?? '');
        $watering = (string)($b['watering_schedule'] ?? '');
        $growth_soil = (string)($b['growth_soil'] ?? '');
        $growth_light = (string)($b['growth_light'] ?? '');
        $growth_climate = (string)($b['growth_climate'] ?? '');
        $ind_days = isset($b['independence_days']) ? (int)$b['independence_days'] : null;
        $qr = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO trees(owner_user_id, species_id, planted_date, health_status, watering_schedule, growth_soil, growth_light, growth_climate, independence_days, qr_token) VALUES (:u,:s,:p,:h,:w,:gs,:gl,:gc,:id,:qr)')->execute([
            'u'=>$u['sub'],'s'=>$species_id,'p'=>$planted,'h'=>$health,'w'=>$watering,'gs'=>$growth_soil,'gl'=>$growth_light,'gc'=>$growth_climate,'id'=>$ind_days,'qr'=>$qr
        ]);
        json_ok(['message'=>'Tree added','qr_token'=>$qr]);

    case 'my-trees':
        $u = require_auth(['sponsor','school']);
        $stmt = $pdo->prepare('SELECT t.*, s.common_name as species_name FROM trees t LEFT JOIN species s ON s.id = t.species_id WHERE t.owner_user_id = :id ORDER BY t.created_at DESC');
        $stmt->execute(['id'=>$u['sub']]);
        json_ok($stmt->fetchAll());

    case 'tree-qr': // lookup by QR token
        require_method(['GET']);
        $token = sanitize_string($_GET['token'] ?? ''); if (!$token) json_fail('token required', 422);
        $stmt = $pdo->prepare('SELECT t.*, u.name as owner_name, u.role as owner_role, s.common_name, s.scientific_name, s.soil, s.light, s.climate, s.watering_schedule as species_watering, s.independence_days as species_independence FROM trees t JOIN users u ON u.id = t.owner_user_id LEFT JOIN species s ON s.id = t.species_id WHERE t.qr_token = :t LIMIT 1');
        $stmt->execute(['t'=>$token]);
        $row = $stmt->fetch(); if (!$row) json_fail('Not found', 404);
        json_ok($row);

    default:
        json_fail('Unknown action', 404);
}
