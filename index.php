<?php
session_start();

// Config
$host = 'localhost';
$user = 'root';
$pass = '';
$dbname = 'autopiese';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    $dbError = 'Database connection failed.';
} else {
    $dbError = '';
    $conn->set_charset('utf8mb4');
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if (empty($dbError)) {
    $seedItems = [
        ['iPhone 16 Pro', 5999, 'images/iphone.png'],
        ['MacBook', 8999, 'images/macbook.png'],
    ];
    $checkStmt = $conn->prepare('SELECT id_piesa FROM piese WHERE denpiesa = ? LIMIT 1');
    $insertStmt = $conn->prepare('INSERT INTO piese (denpiesa, pret, imgpiesa) VALUES (?, ?, ?)');
    foreach ($seedItems as $seed) {
        $checkStmt->bind_param('s', $seed[0]);
        $checkStmt->execute();
        $exists = $checkStmt->get_result()->fetch_assoc();
        if (!$exists) {
            $insertStmt->bind_param('sds', $seed[0], $seed[1], $seed[2]);
            $insertStmt->execute();
        }
    }
    $checkStmt->close();
    $insertStmt->close();
}

// Handle cart actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($dbError)) {
    $action = isset($_POST['action']) ? $_POST['action'] : '';
    $productId = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
    $removedNow = false;

    if ($action === 'update' && $productId > 0) {
        $qty = isset($_POST['qty']) ? (int)$_POST['qty'] : 0;
        if ($qty <= 0) {
            if (isset($_SESSION['cart'][$productId])) {
                unset($_SESSION['cart'][$productId]);
                $removedNow = true;
            }
        } else {
            if (!isset($_SESSION['cart'][$productId])) {
                $stmt = $conn->prepare('SELECT id_piesa, denpiesa, pret, imgpiesa FROM piese WHERE id_piesa = ?');
                $stmt->bind_param('i', $productId);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $_SESSION['cart'][$productId] = [
                        'name' => $row['denpiesa'],
                        'price' => (float)$row['pret'],
                        'img' => $row['imgpiesa'],
                        'qty' => 0,
                    ];
                }
                $stmt->close();
            }
            if (isset($_SESSION['cart'][$productId])) {
                $_SESSION['cart'][$productId]['qty'] = $qty;
            }
        }
    } elseif ($action === 'remove' && $productId > 0) {
        if (isset($_SESSION['cart'][$productId])) {
            unset($_SESSION['cart'][$productId]);
            $removedNow = true;
        }
    }

    if ($removedNow) {
        $_SESSION['skip_repopulate_once'] = true;
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Load products
$products = [];
if (empty($dbError)) {
    $sql = 'SELECT id_piesa, denpiesa, pret, imgpiesa FROM piese ORDER BY id_piesa ASC';
    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
    }
}

if (isset($seedItems) && !empty($seedItems)) {
    $seedNames = [];
    foreach ($seedItems as $seed) {
        $seedNames[] = $seed[0];
    }
    $filtered = [];
    foreach ($products as $product) {
        if (in_array($product['denpiesa'], $seedNames, true)) {
            $filtered[] = $product;
        }
    }
    if (!empty($filtered)) {
        $products = $filtered;
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && empty($dbError) && !empty($products)) {
    if (!empty($_SESSION['skip_repopulate_once'])) {
        unset($_SESSION['skip_repopulate_once']);
    } else {
        foreach ($products as $product) {
            $productId = (int)$product['id_piesa'];
            if (!isset($_SESSION['cart'][$productId])) {
                $_SESSION['cart'][$productId] = [
                    'name' => $product['denpiesa'],
                    'price' => (float)$product['pret'],
                    'img' => $product['imgpiesa'],
                    'qty' => 1,
                ];
            }
        }
    }
}

$productMap = [];
foreach ($products as $product) {
    $productMap[(int)$product['id_piesa']] = $product;
}
foreach ($_SESSION['cart'] as $id => $item) {
    if (isset($productMap[$id])) {
        $_SESSION['cart'][$id]['name'] = $productMap[$id]['denpiesa'];
        $_SESSION['cart'][$id]['price'] = (float)$productMap[$id]['pret'];
        $_SESSION['cart'][$id]['img'] = $productMap[$id]['imgpiesa'];
    }
}

$cartItems = $_SESSION['cart'];
$cartCount = 0;
$cartTotal = 0;
foreach ($cartItems as $item) {
    $qty = (int)$item['qty'];
    if ($qty < 0) {
        $qty = 0;
    }
    $cartCount += $qty;
    $cartTotal += (float)$item['price'] * $qty;
}
$cartUnique = count($cartItems);
?>
<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cos</title>
    <style>
        :root {
            --bg: #f4f4f4;
            --card: #ffffff;
            --text: #2b2b2b;
            --muted: #8a8a8a;
            --line: #cfcfcf;
            --accent: #111111;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Times New Roman", "Georgia", serif;
            color: var(--text);
            background: var(--bg);
            min-height: 100vh;
        }
        .page {
            max-width: 900px;
            margin: 18px auto 40px;
            padding: 0 12px;
        }
        .frame {
            background: var(--card);
            border: 2px solid var(--line);
            padding: 10px;
        }
        .header {
            display: grid;
            grid-template-columns: 1fr auto;
            align-items: center;
            border-bottom: 1px solid var(--line);
            padding: 6px 4px 8px;
        }
        .header h1 {
            margin: 0;
            font-size: 16px;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .tabs {
            display: flex;
            gap: 14px;
            font-size: 12px;
            text-transform: uppercase;
            color: var(--muted);
        }
        .tabs .active {
            color: var(--accent);
            border-bottom: 2px solid var(--accent);
            padding-bottom: 4px;
            font-weight: 700;
        }
        .content {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 10px;
            margin-top: 10px;
        }
        .list {
            border-right: 1px solid var(--line);
            padding-right: 10px;
        }
        .summary {
            padding-left: 8px;
            display: grid;
            gap: 10px;
        }
        .summary .line {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
        }
        .summary .line strong {
            font-size: 16px;
        }
        .items-count {
            font-size: 12px;
            color: var(--muted);
        }
        .product-row {
            display: grid;
            grid-template-columns: 100px 1fr 80px 90px 28px;
            gap: 10px;
            align-items: center;
            padding: 12px 6px;
            border-bottom: 1px solid var(--line);
        }
        .product-row:last-child { border-bottom: none; }
        .product-row img {
            width: 90px;
            height: 70px;
            object-fit: contain;
            border: 1px solid var(--line);
            background: #f8f8f8;
        }
        .product-name {
            font-size: 13px;
            line-height: 1.3;
        }
        .qty-controls {
            display: grid;
            grid-template-columns: 26px 28px 26px;
            border: 1px solid var(--line);
            width: 80px;
            height: 26px;
            align-items: center;
            justify-items: center;
            font-size: 12px;
            background: #f6f6f6;
        }
        .qty-controls button {
            border: none;
            background: transparent;
            cursor: pointer;
            font-weight: 700;
            font-size: 14px;
        }
        .price {
            text-align: right;
            font-weight: 700;
            font-size: 14px;
        }
        .trash {
            width: 22px;
            height: 22px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--line);
            background: #f5f5f5;
            color: var(--text);
            cursor: pointer;
            font-size: 12px;
            line-height: 1;
        }
        .trash img {
            width: 12px;
            height: 12px;
            display: block;
        }
        .summary .line {
            align-items: center;
        }
        .summary .line.total {
            margin-top: 8px;
        }
        .empty, .error {
            padding: 10px;
            border: 1px dashed var(--line);
            background: #fafafa;
            color: var(--muted);
            font-size: 13px;
        }
        @media (max-width: 760px) {
            .content { grid-template-columns: 1fr; }
            .list { border-right: none; padding-right: 0; }
            .summary { padding-left: 0; }
            .product-row { grid-template-columns: 90px 1fr; }
            .price { text-align: left; }
        }
    </style>
</head>
<body>
    <div class="page">
        <div class="frame">
            <div class="header">
                <h1>COS</h1>
                <div class="tabs">
                    <span class="active">COS</span>
                    <span>DATE PERSONALE</span>
                    <span>LIVRARE</span>
                    <span>ACHITARE</span>
                </div>
            </div>

            <div class="content">
                <div class="list">
                    <div class="summary">
                        <div class="line">
                            <span>Din produsele</span>
                            <span class="items-count"><?php echo (int)$cartUnique; ?> produse</span>
                        </div>
                    </div>

                    <?php if (!empty($dbError)): ?>
                        <div class="error"><?php echo h($dbError); ?></div>
                    <?php elseif (empty($cartItems)): ?>
                        <div class="empty">Cosul este gol.</div>
                    <?php else: ?>
                        <?php foreach ($cartItems as $id => $item): ?>
                            <?php $qty = (int)$item['qty']; ?>
                            <div class="product-row">
                                <?php if (!empty($item['img'])): ?>
                                    <img src="<?php echo h($item['img']); ?>" alt="<?php echo h($item['name']); ?>">
                                <?php else: ?>
                                    <div class="empty">Fara imagine</div>
                                <?php endif; ?>
                                <div>
                                    <div class="product-name"><?php echo h($item['name']); ?></div>
                                </div>
                                <div>
                                    <form class="qty-controls" method="post">
                                        <input type="hidden" name="action" value="update">
                                        <input type="hidden" name="product_id" value="<?php echo (int)$id; ?>">
                                        <button type="submit" name="qty" value="<?php echo max(0, $qty - 1); ?>">-</button>
                                        <span><?php echo (int)$qty; ?></span>
                                        <button type="submit" name="qty" value="<?php echo $qty + 1; ?>">+</button>
                                    </form>
                                </div>
                                <div class="price"><?php echo number_format((float)$item['price'], 0, '.', ' '); ?> lei</div>
                                <form method="post">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="product_id" value="<?php echo (int)$id; ?>">
                                    <button class="trash" type="submit" title="Sterge">
                                        <span>&#128465;</span>
                                    </button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div class="summary">
                    <div class="line">
                        <span>Total produse</span>
                        <strong><?php echo (int)$cartCount; ?></strong>
                    </div>
                    <div class="line total">
                        <span>Total cos</span>
                        <strong><?php echo number_format($cartTotal, 0, '.', ' '); ?> lei</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
