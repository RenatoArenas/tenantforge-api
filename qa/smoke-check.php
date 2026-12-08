<?php

declare(strict_types=1);

function request(string $method, string $url, array $headers = [], ?string $body = null): array
{
    $headers = array_merge(['Accept' => 'application/json'], $headers);
    $headerLines = [];
    foreach ($headers as $k => $v) {
        $headerLines[] = $k.': '.$v;
    }
    $opts = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'ignore_errors' => true,
            'timeout' => 10,
        ],
    ];
    if ($body !== null) {
        $opts['http']['content'] = $body;
        $headerLines[] = 'Content-Type: application/json';
        $opts['http']['header'] = implode("\r\n", $headerLines);
    }
    $raw = file_get_contents($url, false, stream_context_create($opts));
    $status = $http_response_header[0] ?? 'NO_RESPONSE';

    return [$status, $raw ?: ''];
}

[$s1, $b1] = request('GET', 'http://127.0.0.1:8000/api/v1/health');
echo "HEALTH $s1 $b1\n";

[$s2, $b2] = request('POST', 'http://127.0.0.1:8000/api/v1/auth/login', [], json_encode([
    'email' => 'spike@tenantforge.test',
    'password' => 'Password1!',
    'tid' => 'demo',
]));
echo "LOGIN $s2\n";
$token = json_decode($b2, true)['access_token'] ?? '';

[$s3, $b3] = request('GET', 'http://127.0.0.1:8000/api/v1/smoke', [
    'Authorization' => 'Bearer '.$token,
    'X-Tenant' => 'demo',
]);
echo "SMOKE $s3 $b3\n";

[$s4, $b4] = request('GET', 'http://127.0.0.1:8000/api/v1/smoke', [
    'X-Tenant' => 'demo',
]);
echo "NO_JWT $s4 $b4\n";

[$s5, $b5] = request('GET', 'http://127.0.0.1:8000/api/v1/smoke', [
    'Authorization' => 'Bearer '.$token,
    'X-Tenant' => 'other',
]);
echo "MISMATCH $s5 $b5\n";
