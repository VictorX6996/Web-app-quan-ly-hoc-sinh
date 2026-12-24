<?php
// Gọi web quản trị SaaS (xem gói, đặt nâng cấp, gửi nhịp tim). Web quản trị lỗi không được làm hỏng web khách.

/** Trả về dữ liệu JSON; ['loi' => ...] khi bị từ chối có lý do; null khi không kết nối được. */
function control_call(string $method, string $path, array $body = []): ?array
{
    if (CONTROL_URL === '' || CONTROL_TOKEN === '') return null;
    $c = curl_init(CONTROL_URL . "/api/$path.php");
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => $method === 'GET' ? 5 : 20,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . CONTROL_TOKEN, 'Content-Type: application/json', 'Accept: application/json']]);
    if ($method !== 'GET') curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($body));
    $r = curl_exec($c);
    $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    $d = is_string($r) ? json_decode($r, true) : null;
    return is_array($d) && in_array($code, [200, 422], true) ? $d : null;
}
