<?php
require_once 'db.php';

$userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 1;

// 1. Consultar billeteras del usuario
$stmtWallets = $pdo->prepare("SELECT currency_code AS currency, FORMAT(balance, 2) AS balance FROM wallets WHERE user_id = :uid ORDER BY id ASC");
$stmtWallets->execute(['uid' => $userId]);
$wallets = $stmtWallets->fetchAll();

// Calcular fondos totales en USD
$totalUsd = "0.00";
foreach ($wallets as $w) {
    if (strtoupper($w['currency']) === 'USD') {
        $totalUsd = $w['balance'];
        break;
    }
}

// 2. Consultar transacciones del usuario
$stmtTx = $pdo->prepare("SELECT title, status, amount, currency_code, created_at FROM transactions WHERE user_id = :uid ORDER BY created_at DESC, id DESC");
$stmtTx->execute(['uid' => $userId]);
$rawTx = $stmtTx->fetchAll();

$meses = ['01'=>'ene.', '02'=>'feb.', '03'=>'mar.', '04'=>'abr.', '05'=>'may.', '06'=>'jun.', '07'=>'jul.', '08'=>'ago.', '09'=>'sep.', '10'=>'oct.', '11'=>'nov.', '12'=>'dic.'];

$transactions = [];
foreach ($rawTx as $tx) {
    $timestamp = strtotime($tx['created_at']);
    $dia = date('d', $timestamp);
    $mes = $meses[date('m', $timestamp)];
    $anio = date('Y', $timestamp);

    $signo = floatval($tx['amount']) >= 0 ? '+' : '';
    $montoFormateado = $signo . number_format(floatval($tx['amount']), 2, '.', '') . ' ' . $tx['currency_code'];

    $transactions[] = [
        "date" => "$dia $mes $anio",
        "title" => $tx['title'],
        "status" => $tx['status'],
        "amount" => $montoFormateado
    ];
}

// 3. Consultar tarjetas y límites desde la base de datos
$cards = [];
try {
    $stmtCards = $pdo->prepare("SELECT id, last_four, expiry_date, cvv, card_type, status, currency_code, monthly_limit, daily_limit, is_dark_card FROM cards WHERE user_id = :uid ORDER BY id ASC");
    $stmtCards->execute(['uid' => $userId]);
    $cardsRows = $stmtCards->fetchAll();

    foreach ($cardsRows as $c) {
        $cards[] = [
            "id"            => (string)$c['id'],
            "last_four"     => $c['last_four'],
            "expiry_date"   => $c['expiry_date'],
            "cvv"           => $c['cvv'],
            "type"          => $c['card_type'],
            "status"        => $c['status'],
            "currency_code" => strtoupper($c['currency_code']),
            "monthly_limit" => floatval($c['monthly_limit']),
            "daily_limit"   => floatval($c['daily_limit']),
            "is_dark_card"  => intval($c['is_dark_card']) === 1
        ];
    }
} catch (Exception $e) {
    // Si la tabla cards aún no existe en BD, se devuelve arreglo vacío para usar respaldo en Flutter
    $cards = [];
}

echo json_encode([
    "total_usd"    => $totalUsd,
    "wallets"      => $wallets,
    "transactions" => $transactions,
    "cards"        => $cards
]);