<?php

declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');


$PRODUCTS = [
  1 => ['id'=>1,'name'=>'Кружка','price'=>193.50],
  2 => ['id'=>2,'name'=>'Ложка','price'=>94.40],
  3 => ['id'=>3,'name'=>'Миска ','price'=>234.20],
  4 => ['id'=>4,'name'=>'Нож','price'=>1200.00],
];

$_SESSION['cart'] ??= []; 


function ok($data = [], int $code = 200) {
  http_response_code($code);
  echo json_encode(['ok'=>true] + $data, JSON_UNESCAPED_UNICODE);
  exit;
}
function fail(string $msg, int $code = 400) {
  http_response_code($code);
  echo json_encode(['ok'=>false, 'error'=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}
function money($n){ return number_format((float)$n, 2, '.', ''); }

function cart_lines(array $cart, array $products): array {
  $lines = [];
  foreach ($cart as $id => $qty) {
    if (!isset($products[$id])) { continue; }
    $p = $products[$id];
    $lines[] = [
      'id' => $p['id'],
      'name' => $p['name'],
      'price' => (float)$p['price'],
      'qty' => (int)$qty,
      'subtotal' => (float)$p['price'] * (int)$qty,
    ];
  }
  return $lines;
}
function cart_total(array $cart, array $products): float {
  $sum = 0.0;
  foreach ($cart as $id=>$qty) {
    if (isset($products[$id])) $sum += $products[$id]['price'] * $qty;
  }
  return $sum;
}

// роутер
$action = $_REQUEST['action'] ?? 'list';

switch ($action) {
  case 'list': { 
    $products = array_values($PRODUCTS);
    $lines = cart_lines($_SESSION['cart'], $PRODUCTS);
    ok([
      'products' => $products,
      'cart' => [
        'lines' => $lines,
        'count' => array_sum($_SESSION['cart']),
        'total' => cart_total($_SESSION['cart'], $PRODUCTS),
      ],
    ]);
  }

  case 'add': {
    $id  = (int)($_POST['id'] ?? 0);
    $qty = max(1, (int)($_POST['qty'] ?? 1));
    if (!isset($PRODUCTS[$id])) fail('Неизвестный продукт');
    $_SESSION['cart'][$id] = ($_SESSION['cart'][$id] ?? 0) + $qty;
    ok(['message'=>'Добавлено', 'cart'=>[
      'lines'=>cart_lines($_SESSION['cart'],$PRODUCTS),
      'count'=>array_sum($_SESSION['cart']),
      'total'=>cart_total($_SESSION['cart'],$PRODUCTS),
    ]]);
  }

  case 'update': {
    
    $json = (string)($_POST['qty'] ?? '');
    $map = json_decode($json, true);
    if (!is_array($map)) fail('Ошибка в количестве');
    foreach ($map as $idStr => $qty) {
      $id = (int)$idStr; $qty = (int)$qty;
      if ($qty <= 0) { unset($_SESSION['cart'][$id]); continue; }
      if (isset($PRODUCTS[$id])) $_SESSION['cart'][$id] = $qty;
    }
    ok(['message'=>'Обновлено', 'cart'=>[
      'lines'=>cart_lines($_SESSION['cart'],$PRODUCTS),
      'count'=>array_sum($_SESSION['cart']),
      'total'=>cart_total($_SESSION['cart'],$PRODUCTS),
    ]]);
  }

  case 'remove': {
    $id = (int)($_POST['id'] ?? 0);
    unset($_SESSION['cart'][$id]);
    ok(['message'=>'Удалено', 'cart'=>[
      'lines'=>cart_lines($_SESSION['cart'],$PRODUCTS),
      'count'=>array_sum($_SESSION['cart']),
      'total'=>cart_total($_SESSION['cart'],$PRODUCTS),
    ]]);
  }

  case 'clear': {
    $_SESSION['cart'] = [];
    ok(['message'=>'Очищено', 'cart'=>[
      'lines'=>[], 'count'=>0, 'total'=>0.0
    ]]);
  }

  case 'cart': {
    ok(['cart'=>[
      'lines'=>cart_lines($_SESSION['cart'],$PRODUCTS),
      'count'=>array_sum($_SESSION['cart']),
      'total'=>cart_total($_SESSION['cart'],$PRODUCTS),
    ]]);
  }

  case 'checkout': {
    $name = trim((string)($_POST['name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    if ($name === '' || $email === '' || $address === '') fail('Все поля обязательны для заполнения');
    if (empty($_SESSION['cart'])) fail('Корзина пуста');
    
    $orderText = "🛒 Новый заказ!\n\n";
    $orderText .= "Имя: $name\nEmail: $email\nАдрес: $address\n\n";
    foreach ($_SESSION['cart'] as $id => $qty) {
        if (!isset($PRODUCTS[$id])) continue; 
        $p = $PRODUCTS[$id];
        $subtotal = $p['price'] * $qty;
        $orderText .= "{$p['name']} x{$qty} = ₽" . number_format($subtotal, 2) . "\n";
    }   

$orderText .= "\nИтого: ₽" . number_format(cart_total($_SESSION['cart'],$PRODUCTS),2);

$token = "333786362:AAF8lfJ0koP6AWtfs8pnNxlx6SlwQm8tKoA";
$chatId = "887435274";
$response = file_get_contents("https://api.telegram.org/bot$token/sendMessage?" . http_build_query([
    "chat_id" => $chatId,
    "text"   => $orderText,
]));
    
    
    

    $orderId = strtoupper(bin2hex(random_bytes(4)));
    $_SESSION['last_order'] = [
      'id'=>$orderId,
      'name'=>$name, 'email'=>$email, 'address'=>$address,
      'items'=>$_SESSION['cart'], 'placed_at'=>date('Y-m-d H:i:s'),
      'total'=>cart_total($_SESSION['cart'],$PRODUCTS),
    ];
    $_SESSION['cart'] = [];
    ok(['message'=>'Заказ оформлен', 'orderId'=>$orderId]);
    

}

  default: fail('Unknown action', 404);
}
