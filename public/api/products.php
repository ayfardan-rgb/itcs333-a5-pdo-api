<?php
declare(strict_types=1);

error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/db.php';

function respond(int $status, mixed $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function parse_id(): ?int
{
    if (!isset($_GET['id']) || !is_string($_GET['id'])) {
        return null;
    }
    $raw = trim($_GET['id']);
    if ($raw === '' || !ctype_digit($raw)) {
        return null;
    }
    $id = (int) $raw;
    return $id > 0 ? $id : null;
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function validate_product(array $input): array
{
    $errors = [];

    $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
    $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
    if ($name === '' || $nameLen < 1 || $nameLen > 100) {
        $errors['name'] = 'required, 1-100 chars';
    }

    if (
        !isset($input['price'])
        || is_bool($input['price'])
        || (!is_int($input['price']) && !is_float($input['price']) && !(is_string($input['price']) && is_numeric($input['price'])))
    ) {
        $errors['price'] = 'required, number >= 0';
    } else {
        $price = (float) $input['price'];
        if (!is_finite($price) || $price < 0) {
            $errors['price'] = 'required, number >= 0';
        }
    }

    $stock = 0;
    if (array_key_exists('stock', $input) && $input['stock'] !== null && $input['stock'] !== '') {
        if (is_bool($input['stock'])) {
            $errors['stock'] = 'int >= 0';
        } elseif (is_int($input['stock'])) {
            $stock = $input['stock'];
        } elseif (is_string($input['stock']) && preg_match('/^-?\d+$/', trim($input['stock']))) {
            $stock = (int) trim($input['stock']);
        } else {
            $errors['stock'] = 'int >= 0';
        }

        if (!isset($errors['stock']) && $stock < 0) {
            $errors['stock'] = 'int >= 0';
        }
    }

    if ($errors !== []) {
        return ['errors' => $errors];
    }

    return [
        'data' => [
            'name'  => $name,
            'price' => (float) $input['price'],
            'stock' => $stock,
        ],
    ];
}

function format_row(array $row): array
{
    return [
        'id'    => (int) $row['id'],
        'name'  => (string) $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$hasIdParam = array_key_exists('id', $_GET);

if ($method === 'GET') {
    if (!$hasIdParam) {
        $stmt = $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id ASC');
        $rows = array_map('format_row', $stmt->fetchAll());
        respond(200, $rows);
    }

    $id = parse_id();
    if ($id === null) {
        respond(404, ['error' => 'not found']);
    }

    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if ($row === false) {
        respond(404, ['error' => 'not found']);
    }

    respond(200, format_row($row));
}

if ($method === 'POST') {
    $checked = validate_product(read_json_body());
    if (isset($checked['errors'])) {
        respond(422, ['error' => 'validation', 'fields' => $checked['errors']]);
    }

    $d = $checked['data'];
    $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
    $stmt->execute([
        ':name'  => $d['name'],
        ':price' => $d['price'],
        ':stock' => $d['stock'],
    ]);

    $id = (int) $pdo->lastInsertId();
    respond(201, [
        'id'    => $id,
        'name'  => $d['name'],
        'price' => $d['price'],
        'stock' => $d['stock'],
    ]);
}

if ($method === 'PUT') {
    $id = parse_id();
    if ($id === null) {
        respond(404, ['error' => 'not found']);
    }

    $exists = $pdo->prepare('SELECT id FROM products WHERE id = :id');
    $exists->execute([':id' => $id]);
    if ($exists->fetch() === false) {
        respond(404, ['error' => 'not found']);
    }

    $checked = validate_product(read_json_body());
    if (isset($checked['errors'])) {
        respond(422, ['error' => 'validation', 'fields' => $checked['errors']]);
    }

    $d = $checked['data'];
    $stmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
    $stmt->execute([
        ':id'    => $id,
        ':name'  => $d['name'],
        ':price' => $d['price'],
        ':stock' => $d['stock'],
    ]);

    respond(200, [
        'id'    => $id,
        'name'  => $d['name'],
        'price' => $d['price'],
        'stock' => $d['stock'],
    ]);
}

if ($method === 'DELETE') {
    $id = parse_id();
    if ($id === null) {
        respond(404, ['error' => 'not found']);
    }

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if ($stmt->rowCount() === 0) {
        respond(404, ['error' => 'not found']);
    }

    respond(200, ['deleted' => true]);
}

respond(405, ['error' => 'method not allowed']);