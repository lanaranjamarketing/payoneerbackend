<?php
require_once 'db.php';

$userId = isset($_GET['user_id']) ? intval($_GET['user_id']) : 1;

// 1. Consultar billeteras del usuario
$stmtWallets = $pdo->prepare("SELECT currency_code AS currency, FORMAT(balance, 2) AS balance FROM wallets WHERE user_id = :uid ORDER BY id ASC");
$stmtWallets->execute(['uid' => $userId]);
$wallets = $stmtWallets->fetchAll();

// Calcular fondos totales en USD (para el demo toma el saldo USD principal)
$totalUsd = "0.00";
foreach ($wallets as $w) {
    if ($w['currency'] === 'USD') {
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

echo json_encode([
    "total_usd" => $totalUsd,
    "wallets" => $wallets,
    "transactions" => $transactions
]);