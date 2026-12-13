<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

session_set_cookie_params([
    'lifetime' => 60 * 60 * 24 * 30,
    'path' => '/',
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function input_body(): array
{
    $body = json_decode(file_get_contents('php://input'), true);
    return is_array($body) ? $body : [];
}

function text_value($value, int $max = 200): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    if (function_exists('mb_strlen') && mb_strlen($value) > $max) {
        return null;
    }
    return strlen($value) <= $max ? $value : null;
}

function whole_number($value, bool $allowNull = false): ?int
{
    if ($value === null || $value === '') {
        return $allowNull ? null : 0;
    }
    if (is_int($value)) {
        $number = $value;
    } elseif (is_string($value) && preg_match('/^\d+$/', $value)) {
        $number = (int) $value;
    } else {
        return null;
    }
    return $number >= 0 ? $number : null;
}

function valid_photo($photo): bool
{
    if ($photo === null || $photo === '') {
        return true;
    }
    if (!is_string($photo) || strpos($photo, 'data:image/jpeg;base64,') !== 0) {
        return false;
    }
    return strlen($photo) <= 300 * 1024;
}

$action = (string) ($_GET['action'] ?? '');
$body = input_body();

if ($action === 'login') {
    if (hash_equals(APP_PASSWORD, (string) ($body['password'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['ok'] = 1;
        out(['ok' => true]);
    }
    usleep(500000);
    out(['error' => 'Wrong password. Try again.'], 401);
}

if ($action === 'logout') {
    if (!empty($_SESSION['ok'])) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
    out(['ok' => true]);
}

if ($action === 'me') {
    out(['ok' => !empty($_SESSION['ok'])]);
}

if (empty($_SESSION['ok'])) {
    out(['error' => 'Not signed in'], 401);
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (Throwable $e) {
    out(['error' => 'Cannot connect to the database. Check config.php.'], 500);
}

function category_id(PDO $pdo, string $name, ?string $color = null): int
{
    $st = $pdo->prepare('SELECT id FROM categories WHERE LOWER(name) = LOWER(?) LIMIT 1');
    $st->execute([$name]);
    $id = $st->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $pal = ['#2f6f5e', '#d9822b', '#3b6fd4', '#b84a8a', '#7a5cc8', '#c2453a', '#4a9aa8', '#8a8a30'];
    $color = is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : $pal[random_int(0, count($pal) - 1)];
    $st = $pdo->prepare('INSERT INTO categories (name, color) VALUES (?, ?)');
    $st->execute([$name, $color]);
    return (int) $pdo->lastInsertId();
}

function tag_id(PDO $pdo, string $name, ?string $color = null): int
{
    $st = $pdo->prepare('SELECT id FROM tags WHERE LOWER(name) = LOWER(?) LIMIT 1');
    $st->execute([$name]);
    $id = $st->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    $pal = ['#2f6f5e', '#d9822b', '#3b6fd4', '#b84a8a', '#7a5cc8', '#c2453a', '#4a9aa8', '#8a8a30'];
    $color = is_string($color) && preg_match('/^#[0-9a-f]{6}$/i', $color) ? strtolower($color) : $pal[random_int(0, count($pal) - 1)];
    $st = $pdo->prepare('INSERT INTO tags (name, color) VALUES (?, ?)');
    $st->execute([$name, $color]);
    return (int) $pdo->lastInsertId();
}

function history_row(PDO $pdo, ?int $itemId, string $itemName, ?int $locationId, string $locationName, int $delta, int $totalAfter, string $type): void
{
    $st = $pdo->prepare('INSERT INTO stock_history (item_id, item_name, location_id, location_name, delta, total_after, type, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())');
    $st->execute([$itemId, $itemName, $locationId, $locationName, $delta, $totalAfter, $type]);
}

function item_row(PDO $pdo, array $row): array
{
    $tagSt = $pdo->prepare('SELECT tag_id FROM item_tags WHERE item_id = ? ORDER BY tag_id');
    $tagSt->execute([(int) $row['id']]);
    $tags = array_map('intval', $tagSt->fetchAll(PDO::FETCH_COLUMN));

    $stockSt = $pdo->prepare('SELECT location_id, qty FROM item_stock WHERE item_id = ?');
    $stockSt->execute([(int) $row['id']]);
    $stock = [];
    $total = 0;
    foreach ($stockSt as $stockRow) {
        $qty = (int) $stockRow['qty'];
        $stock[(string) $stockRow['location_id']] = $qty;
        $total += $qty;
    }

    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'description' => $row['description'],
        'photo' => $row['photo'],
        'unit' => $row['unit'],
        'supplier' => $row['supplier'],
        'category_id' => $row['category_id'] === null ? null : (int) $row['category_id'],
        'category' => $row['category_name'],
        'low_stock_at' => $row['low_stock_at'] === null ? null : (int) $row['low_stock_at'],
        'tags' => $tags,
        'stock' => $stock,
        'total' => $total,
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

try {
    switch ($action) {
        case 'all':
            $categorySt = $pdo->query('SELECT id, name, color FROM categories ORDER BY name');
            $categories = $categorySt->fetchAll();
            $tagSt = $pdo->query('SELECT id, name, color FROM tags ORDER BY name');
            $tags = $tagSt->fetchAll();
            $locationSt = $pdo->query('SELECT id, name FROM locations ORDER BY id');
            $locations = $locationSt->fetchAll();

            $itemSt = $pdo->query(
                'SELECT i.*, c.name AS category_name
                 FROM items i
                 LEFT JOIN categories c ON c.id = i.category_id
                 ORDER BY i.name'
            );
            $items = [];
            foreach ($itemSt as $row) {
                $items[] = item_row($pdo, $row);
            }
            out(['items' => $items, 'categories' => $categories, 'tags' => $tags, 'locations' => $locations]);

        case 'item_save':
            $id = isset($body['id']) ? (int) $body['id'] : 0;
            $name = text_value($body['name'] ?? null, 200);
            $description = array_key_exists('description', $body) || array_key_exists('desc', $body)
                ? text_value($body['description'] ?? $body['desc'] ?? null, 65535)
                : null;
            $photo = array_key_exists('photo', $body) ? $body['photo'] : null;
            if (!valid_photo($photo)) {
                out(['error' => 'The photo must be a JPEG under 300 KB.'], 400);
            }
            $unit = array_key_exists('unit', $body) ? text_value($body['unit'] ?? null, 40) : null;
            $supplier = array_key_exists('supplier', $body) ? text_value($body['supplier'] ?? null, 200) : null;
            $low = array_key_exists('low_stock_at', $body) ? whole_number($body['low_stock_at'], true) : (array_key_exists('min', $body) ? whole_number($body['min'], true) : null);
            if (array_key_exists('low_stock_at', $body) && $body['low_stock_at'] === '') {
                $low = null;
            }
            if (array_key_exists('min', $body) && $body['min'] === '') {
                $low = null;
            }
            if ($low === null && (isset($body['low_stock_at']) || isset($body['min'])) && (($body['low_stock_at'] ?? $body['min']) !== '' && ($body['low_stock_at'] ?? $body['min']) !== null)) {
                out(['error' => 'Low-stock warning must be a whole number 0 or more.'], 400);
            }
            if (!is_array($body['stock'] ?? null) && $body['stock'] !== null) {
                out(['error' => 'Stock must be provided as location quantities.'], 400);
            }

            $pdo->beginTransaction();
            $old = null;
            if ($id > 0) {
                $st = $pdo->prepare('SELECT i.*, c.name AS category_name FROM items i LEFT JOIN categories c ON c.id = i.category_id WHERE i.id = ?');
                $st->execute([$id]);
                $old = $st->fetch();
                if (!$old) {
                    $pdo->rollBack();
                    out(['error' => 'Item not found.'], 404);
                }
                if ($name === null) {
                    $name = (string) $old['name'];
                }
                if (!array_key_exists('description', $body) && !array_key_exists('desc', $body)) {
                    $description = $old['description'];
                }
                if (!array_key_exists('unit', $body)) {
                    $unit = $old['unit'];
                }
                if (!array_key_exists('supplier', $body)) {
                    $supplier = $old['supplier'];
                }
                if (!array_key_exists('low_stock_at', $body) && !array_key_exists('min', $body)) {
                    $low = $old['low_stock_at'] === null ? null : (int) $old['low_stock_at'];
                }
            }
            if ($name === null) {
                out(['error' => 'Please enter a name.'], 400);
            }

            $categoryName = trim((string) ($body['category'] ?? ($old['category_name'] ?? '')));
            $categoryId = null;
            if ($categoryName !== '') {
                $categoryId = category_id($pdo, $categoryName);
            } elseif (isset($body['category_id'])) {
                $categoryId = $body['category_id'] === null ? null : (int) $body['category_id'];
                $check = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
                $check->execute([$categoryId]);
                if ($categoryId !== null && !$check->fetchColumn()) {
                    throw new InvalidArgumentException('Category not found.');
                }
            } elseif ($old) {
                $categoryId = $old['category_id'] === null ? null : (int) $old['category_id'];
            }

            $tagIds = [];
            if (isset($body['tags'])) {
                foreach ($body['tags'] as $tag) {
                    if (is_array($tag) && isset($tag['id'])) {
                        $tagIds[(int) $tag['id']] = (int) $tag['id'];
                    } elseif (is_int($tag) || ctype_digit((string) $tag)) {
                        $tagIds[(int) $tag] = (int) $tag;
                    } else {
                        $tagName = text_value($tag, 100);
                        if ($tagName !== null) {
                            $tagIds[tag_id($pdo, $tagName)] = tag_id($pdo, $tagName);
                        }
                    }
                }
                foreach (array_keys($tagIds) as $tagId) {
                    $check = $pdo->prepare('SELECT id FROM tags WHERE id = ?');
                    $check->execute([$tagId]);
                    if (!$check->fetchColumn()) {
                        throw new InvalidArgumentException('Tag not found.');
                    }
                }
            } elseif ($old) {
                $st = $pdo->prepare('SELECT tag_id FROM item_tags WHERE item_id = ?');
                $st->execute([$id]);
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tagId) {
                    $tagIds[(int) $tagId] = (int) $tagId;
                }
            }

            $stockInput = $body['stock'] ?? [];
            $stock = [];
            if (is_array($stockInput)) {
                foreach ($stockInput as $locationId => $qty) {
                    $locationId = (int) $locationId;
                    $qtyValue = whole_number($qty);
                    if ($locationId <= 0 || $qtyValue === null) {
                        throw new InvalidArgumentException('Quantities must be whole numbers 0 or more.');
                    }
                    $check = $pdo->prepare('SELECT name FROM locations WHERE id = ?');
                    $check->execute([$locationId]);
                    $locationName = $check->fetchColumn();
                    if ($locationName === false) {
                        throw new InvalidArgumentException('Location not found.');
                    }
                    $stock[$locationId] = ['qty' => $qtyValue, 'name' => (string) $locationName];
                }
            } elseif ($old) {
                $st = $pdo->prepare('SELECT s.location_id, s.qty, l.name FROM item_stock s JOIN locations l ON l.id = s.location_id WHERE s.item_id = ?');
                $st->execute([$id]);
                foreach ($st as $row) {
                    $stock[(int) $row['location_id']] = ['qty' => (int) $row['qty'], 'name' => (string) $row['name']];
                }
            }

            $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
            if ($old) {
                $photoValue = array_key_exists('photo', $body) ? $photo : $old['photo'];
                $st = $pdo->prepare('UPDATE items SET name=?, description=?, photo=?, unit=?, supplier=?, category_id=?, low_stock_at=?, updated_at=? WHERE id=?');
                $st->execute([$name, $description, $photoValue, $unit, $supplier, $categoryId, $low, $now, $id]);
                $itemId = $id;
                $itemName = $name;
            } else {
                $st = $pdo->prepare('INSERT INTO items (name, description, photo, unit, supplier, category_id, low_stock_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $st->execute([$name, $description, $photo, $unit, $supplier, $categoryId, $low, $now, $now]);
                $itemId = (int) $pdo->lastInsertId();
                $itemName = $name;
            }

            $pdo->prepare('DELETE FROM item_tags WHERE item_id = ?')->execute([$itemId]);
            $tagSt = $pdo->prepare('INSERT INTO item_tags (item_id, tag_id) VALUES (?, ?)');
            foreach (array_keys($tagIds) as $tagId) {
                $tagSt->execute([$itemId, $tagId]);
            }

            $oldStock = [];
            if ($old) {
                $st = $pdo->prepare('SELECT location_id, qty FROM item_stock WHERE item_id = ?');
                $st->execute([$itemId]);
                foreach ($st as $row) {
                    $oldStock[(int) $row['location_id']] = (int) $row['qty'];
                }
            }

            $pdo->prepare('DELETE FROM item_stock WHERE item_id = ?')->execute([$itemId]);
            $stockSt = $pdo->prepare('INSERT INTO item_stock (item_id, location_id, qty) VALUES (?, ?, ?)');
            $newTotal = 0;
            foreach ($stock as $locationId => $stockRow) {
                $qty = $stockRow['qty'];
                $stockSt->execute([$itemId, $locationId, $qty]);
                $newTotal += $qty;
            }

            foreach ($stock as $locationId => $stockRow) {
                $oldQty = $old ? ($oldStock[$locationId] ?? 0) : 0;
                $delta = $stockRow['qty'] - $oldQty;
                if ($delta !== 0) {
                    history_row($pdo, $itemId, $itemName, $locationId, $stockRow['name'], $delta, $newTotal, $old ? 'edit' : 'new');
                }
            }
            $pdo->commit();

            $st = $pdo->prepare('SELECT i.*, c.name AS category_name FROM items i LEFT JOIN categories c ON c.id=i.category_id WHERE i.id=?');
            $st->execute([$itemId]);
            out(['ok' => true, 'item' => item_row($pdo, $st->fetch())]);

        case 'item_adjust':
            $id = (int) ($body['id'] ?? 0);
            $locationId = (int) ($body['location_id'] ?? 0);
            $delta = (int) ($body['delta'] ?? 0);
            if ($id <= 0 || $locationId <= 0 || !in_array($delta, [1, -1], true)) {
                out(['error' => 'Adjustment must be +1 or -1.'], 400);
            }
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT i.name, l.name AS location_name FROM items i JOIN item_stock s ON s.item_id=i.id JOIN locations l ON l.id=s.location_id WHERE i.id=? AND s.location_id=?');
            $st->execute([$id, $locationId]);
            $row = $st->fetch();
            if (!$row) {
                $st = $pdo->prepare('SELECT i.name, l.name AS location_name FROM items i JOIN locations l ON l.id=? WHERE i.id=?');
                $st->execute([$locationId, $id]);
                $row = $st->fetch();
            }
            if (!$row) {
                $pdo->rollBack();
                out(['error' => 'Item or location not found.'], 404);
            }
            $st = $pdo->prepare('SELECT qty FROM item_stock WHERE item_id=? AND location_id=?');
            $st->execute([$id, $locationId]);
            $current = $st->fetchColumn();
            $current = $current === false ? 0 : (int) $current;
            $next = $current + $delta;
            if ($next < 0) {
                $pdo->rollBack();
                out(['error' => 'Quantity cannot go below 0.'], 400);
            }
            $st = $pdo->prepare('REPLACE INTO item_stock (item_id, location_id, qty) VALUES (?, ?, ?)');
            $st->execute([$id, $locationId, $next]);
            $st = $pdo->prepare('SELECT COALESCE(SUM(qty),0) FROM item_stock WHERE item_id=?');
            $st->execute([$id]);
            $total = (int) $st->fetchColumn();
            $pdo->prepare('UPDATE items SET updated_at=NOW() WHERE id=?')->execute([$id]);
            history_row($pdo, $id, (string) $row['name'], $locationId, (string) $row['location_name'], $delta, $total, 'adjust');
            $pdo->commit();
            out(['ok' => true, 'qty' => $next, 'total' => $total]);

        case 'item_delete':
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                out(['error' => 'Item not found.'], 400);
            }
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT name FROM items WHERE id=?');
            $st->execute([$id]);
            $name = $st->fetchColumn();
            if ($name === false) {
                $pdo->rollBack();
                out(['error' => 'Item not found.'], 404);
            }
            $st = $pdo->prepare('SELECT COALESCE(SUM(qty),0) FROM item_stock WHERE item_id=?');
            $st->execute([$id]);
            $total = (int) $st->fetchColumn();
            history_row($pdo, $id, (string) $name, null, 'All locations', -$total, 0, 'removed');
            $pdo->prepare('DELETE FROM items WHERE id=?')->execute([$id]);
            $pdo->commit();
            out(['ok' => true]);

        case 'category_save':
        case 'tag_save':
            $isCategory = $action === 'category_save';
            $table = $isCategory ? 'categories' : 'tags';
            $id = (int) ($body['id'] ?? 0);
            $name = text_value($body['name'] ?? null, 100);
            if ($name === null && $id > 0) {
                $st = $pdo->prepare('SELECT name FROM ' . $table . ' WHERE id=?');
                $st->execute([$id]);
                $name = text_value($st->fetchColumn(), 100);
            }
            $color = (string) ($body['color'] ?? '');
            if ($name === null) {
                out(['error' => 'Name is required.'], 400);
            }
            if (!preg_match('/^#[0-9a-f]{6}$/i', $color)) {
                out(['error' => 'Color must look like #rrggbb.'], 400);
            }
            $st = $pdo->prepare('SELECT id FROM ' . $table . ' WHERE LOWER(name)=LOWER(?)' . ($id > 0 ? ' AND id<>?' : '') . ' LIMIT 1');
            $st->execute($id > 0 ? [$name, $id] : [$name]);
            if ($st->fetchColumn() !== false) {
                out(['error' => '"' . $name . '" already exists.'], 400);
            }
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE ' . $table . ' SET name=?, color=? WHERE id=?');
                $st->execute([$name, strtolower($color), $id]);
            } else {
                $st = $pdo->prepare('INSERT INTO ' . $table . ' (name, color) VALUES (?, ?)');
                $st->execute([$name, strtolower($color)]);
                $id = (int) $pdo->lastInsertId();
            }
            out(['ok' => true, 'id' => $id]);

        case 'category_delete':
        case 'tag_delete':
            $table = $action === 'category_delete' ? 'categories' : 'tags';
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                out(['error' => 'Not found.'], 404);
            }
            $pdo->prepare('DELETE FROM ' . $table . ' WHERE id=?')->execute([$id]);
            out(['ok' => true]);

        case 'location_add':
            $name = text_value($body['name'] ?? null, 100);
            if ($name === null) {
                out(['error' => 'Location name is required.'], 400);
            }
            $st = $pdo->prepare('SELECT id FROM locations WHERE LOWER(name)=LOWER(?)');
            $st->execute([$name]);
            if ($st->fetchColumn() !== false) {
                out(['error' => '"' . $name . '" already exists.'], 400);
            }
            $st = $pdo->prepare('INSERT INTO locations (name) VALUES (?)');
            $st->execute([$name]);
            out(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);

        case 'location_delete':
            $id = (int) ($body['id'] ?? 0);
            if ($id <= 0) {
                out(['error' => 'Location not found.'], 404);
            }
            if ($id === 1) {
                out(['error' => 'The Main location cannot be deleted.'], 400);
            }
            $st = $pdo->prepare('SELECT COALESCE(SUM(qty),0) FROM item_stock WHERE location_id=?');
            $st->execute([$id]);
            if ((int) $st->fetchColumn() > 0) {
                out(['error' => 'Move the stock out of this location first.'], 400);
            }
            $pdo->prepare('DELETE FROM locations WHERE id=?')->execute([$id]);
            out(['ok' => true]);

        case 'history':
            $before = (int) ($_GET['before'] ?? 0);
            $limit = max(1, min(50, (int) ($_GET['limit'] ?? 50)));
            $sql = 'SELECT id, item_id, item_name, location_id, location_name, delta, total_after, type, created_at FROM stock_history';
            $params = [];
            if ($before > 0) {
                $sql .= ' WHERE id < ?';
                $params[] = $before;
            }
            $sql .= ' ORDER BY id DESC LIMIT ' . $limit;
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $rows = [];
            foreach ($st as $row) {
                $rows[] = [
                    'id' => (int) $row['id'],
                    'item_id' => $row['item_id'] === null ? null : (int) $row['item_id'],
                    'item_name' => $row['item_name'],
                    'location_id' => $row['location_id'] === null ? null : (int) $row['location_id'],
                    'location_name' => $row['location_name'],
                    'delta' => (int) $row['delta'],
                    'total_after' => (int) $row['total_after'],
                    'type' => $row['type'],
                    'created_at' => $row['created_at'],
                ];
            }
            out(['history' => $rows]);

        case 'dashboard':
            $st = $pdo->query(
                'SELECT i.id, i.name, i.category_id, i.low_stock_at, c.name AS category_name,
                        COALESCE(SUM(s.qty),0) AS total
                 FROM items i
                 LEFT JOIN categories c ON c.id=i.category_id
                 LEFT JOIN item_stock s ON s.item_id=i.id
                 GROUP BY i.id'
            );
            $items = $st->fetchAll();
            out(['items' => $items]);

        default:
            out(['error' => 'Unknown action'], 400);
    }
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    out(['error' => $e->getMessage()], 400);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    out(['error' => 'Database error'], 500);
}
