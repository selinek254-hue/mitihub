<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

// Run DB migrations and seed initial data
// Idempotent: Safe to re-run; will not duplicate seeded data.

require_method(['GET']);
$pdo = db();

migrate();

$result = [
    'migrated' => true,
    'admin_seeded' => false,
    'seeded_species' => [],
    'notes' => [],
];

// Seed default admin if none exists
$adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
if ($adminCount === 0) {
    $email = 'admin@mitihub.local';
    $password = 'ChangeMe123!';
    $name = 'Super Admin';
    $stmt = $pdo->prepare('INSERT INTO users(email, password_hash, role, name, status, locale) VALUES(:email, :hash, :role, :name, :status, :locale)');
    $stmt->execute([
        'email' => $email,
        'hash' => hash_password($password),
        'role' => 'admin',
        'name' => $name,
        'status' => 'approved',
        'locale' => 'sw',
    ]);
    $result['admin_seeded'] = true;
    $result['notes'][] = 'Default admin created. Please change password after first login.';
    $result['notes'][] = 'email: ' . $email . ', password: ' . $password;
}

// Seed common species if table is empty or missing entries
$defaults = [
    ['common_name' => 'Moringa', 'scientific_name' => 'Moringa oleifera'],
    ['common_name' => 'Grevillea', 'scientific_name' => 'Grevillea robusta'],
    ['common_name' => 'Avocado', 'scientific_name' => 'Persea americana'],
    ['common_name' => 'Mango', 'scientific_name' => 'Mangifera indica'],
];

foreach ($defaults as $sp) {
    $check = $pdo->prepare('SELECT id FROM species WHERE common_name = :c LIMIT 1');
    $check->execute(['c' => $sp['common_name']]);
    if (!$check->fetch()) {
        $pdo->prepare('INSERT INTO species(common_name, scientific_name) VALUES(:c,:s)')->execute([
            'c' => $sp['common_name'],
            's' => $sp['scientific_name'],
        ]);
        $result['seeded_species'][] = $sp['common_name'];
    }
}

if (!getenv('MITIHUB_JWT_SECRET')) {
    $result['notes'][] = 'Warning: MITIHUB_JWT_SECRET is not set. Set a strong secret for production.';
}

json_ok($result);
