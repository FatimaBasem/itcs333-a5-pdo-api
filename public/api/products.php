<?php
declare(strict_types=1);
header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];


$input = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    $input = [];
}


function respond($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function validateProduct(array $data): array
{
    $errors = [];

    $rawName = $data['name'] ?? null;
    $name = is_string($rawName) ? trim($rawName) : '';

    if ($name === '' || mb_strlen($name) > 100) {
        $errors['name'] = 'Name is required and must be 1-100 characters.';
    }

    if (!isset($data['price']) ||
        is_bool($data['price']) ||
        !is_numeric($data['price']) ||
        (float)$data['price'] < 0) {
        $errors['price'] = 'Price must be a number greater than or equal to 0.';
    }

    $stock = $data['stock'] ?? 0;

    if (
        !(is_int($stock) ||
          (is_string($stock) && ctype_digit($stock))) ||
        (int)$stock < 0
    ) {
        $errors['stock'] = 'Stock must be a non-negative integer.';
    }

    return $errors;
}

try {

    switch ($method) {

        case 'GET':

            if (isset($_GET['id'])) {

                $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);

                if (!$id || $id < 1) {
                    respond(['error' => 'not found'], 404);
                }

                $stmt = $pdo->prepare(
                    "SELECT id, name, price, stock
                     FROM products WHERE id = ?"
                );

                $stmt->execute([$id]);

                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    respond(['error' => 'not found'], 404);
                }

                respond($product, 200);

            } else {

                $stmt = $pdo->prepare(
                    "SELECT id, name, price, stock
                     FROM products ORDER BY id ASC"
                );

                $stmt->execute();

                respond($stmt->fetchAll(PDO::FETCH_ASSOC), 200);
            }

            break;

        
        case 'POST':

            $errors = validateProduct($input);

            if (!empty($errors)) {
                respond([
                    'error' => 'validation',
                    'fields' => $errors
                ], 422);
            }

            $name = trim($input['name']);
            $price = (float)$input['price'];
            $stock = (int)($input['stock'] ?? 0);

            $stmt = $pdo->prepare(
                "INSERT INTO products (name, price, stock)
                 VALUES (?, ?, ?)"
            );

            $stmt->execute([$name, $price, $stock]);

            $id = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                "SELECT id, name, price, stock
                 FROM products WHERE id = ?"
            );

            $stmt->execute([$id]);

            respond($stmt->fetch(PDO::FETCH_ASSOC), 201);

            break;

        
        case 'PUT':

            $id = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                respond(['error' => 'not found'], 404);
            }

            $stmt = $pdo->prepare(
                "SELECT id FROM products WHERE id = ?"
            );

            $stmt->execute([$id]);

            if (!$stmt->fetch()) {
                respond(['error' => 'not found'], 404);
            }

            $errors = validateProduct($input);

            if (!empty($errors)) {
                respond([
                    'error' => 'validation',
                    'fields' => $errors
                ], 422);
            }

            $name = trim($input['name']);
            $price = (float)$input['price'];
            $stock = (int)($input['stock'] ?? 0);

            $stmt = $pdo->prepare(
                "UPDATE products
                 SET name = ?, price = ?, stock = ?
                 WHERE id = ?"
            );

            $stmt->execute([$name, $price, $stock, $id]);

            $stmt = $pdo->prepare(
                "SELECT id, name, price, stock
                 FROM products WHERE id = ?"
            );

            $stmt->execute([$id]);

            respond($stmt->fetch(PDO::FETCH_ASSOC), 200);

            break;

        
        case 'DELETE':

            $id = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                respond(['error' => 'not found'], 404);
            }

            $stmt = $pdo->prepare(
                "DELETE FROM products WHERE id = ?"
            );

            $stmt->execute([$id]);

            if ($stmt->rowCount() === 0) {
                respond(['error' => 'not found'], 404);
            }

            respond(['deleted' => true], 200);

            break;

        default:

            header('Allow: GET, POST, PUT, DELETE');

            respond(['error' => 'method not allowed'], 405);
    }

} catch (Throwable $e) {

    respond(['error' => 'internal server error'], 500);
}