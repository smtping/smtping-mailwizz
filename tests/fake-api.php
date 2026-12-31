<?php
// The key "fail-502" answers 502 to everything, and counts what it receives.
if (preg_match('/^fail-(\d+)$/', $_SERVER['HTTP_X_API_KEY'] ?? '', $m)) {
    file_put_contents(sys_get_temp_dir().'/smtping-received', '+', FILE_APPEND | LOCK_EX);
    http_response_code((int) $m[1]);
    echo '{"error":"x"}';

    return;
}
// A fake SMTPing API for the tests. The API key chooses the answer: "new" (today) or "old" (a list from before the two
// catch-all facts: no facts, no counts, a retired verdict, and one row without a band).
$new = ($_SERVER['HTTP_X_API_KEY'] ?? '') === 'new';
$rows = $new ? [
    ['email' => 'risky@corp.example', 'status' => 'risky', 'band' => 'judgement', 'catchAllDomain' => 'unknown', 'catchAllResolved' => false],
    ['email' => 'ok@catchall.example', 'status' => 'valid', 'band' => 'safe', 'catchAllDomain' => 'yes', 'catchAllResolved' => true],
    ['email' => 'gone@catchall.example', 'status' => 'invalid', 'band' => 'avoid', 'catchAllDomain' => 'yes', 'catchAllResolved' => true],
    ['email' => 'any@catchall.example', 'status' => 'catchall', 'band' => 'judgement', 'catchAllDomain' => 'yes', 'catchAllResolved' => false],
    ['email' => 'later@corp.example', 'status' => 'a_future_verdict', 'band' => 'judgement'],
] : [
    ['email' => 'info@catchall.example', 'status' => 'valid_catchall'],
    ['email' => 'ok@corp.example', 'status' => 'valid', 'band' => 'safe'],
    ['email' => 'gone@corp.example', 'status' => 'invalid', 'band' => 'avoid'],
    ['email' => 'who@corp.example', 'status' => 'unknown', 'band' => 'judgement'],
];
$summary = ['valid' => 1, 'invalid' => 1, 'risky' => 3, 'unknown' => 0] + ($new ? ['catchAllResolvedValid' => 1, 'catchAllResolvedInvalid' => 1] : []);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode((string)file_get_contents('php://input'), true) ?: [];

if ($path === '/verify/single') {
    $found = array_values(array_filter($rows, function ($r) use ($body) { return $r['email'] === ($body['email'] ?? ''); }));
    $answer = $found ? $found[0] : ['email' => $body['email'] ?? '', 'status' => 'unknown', 'band' => 'judgement'];
} elseif ($path === '/verify/bulk') {
    $answer = ['jobId' => 'job-1'];
} elseif ($path === '/verify/bulk/job-1') {
    $answer = ['jobId' => 'job-1', 'status' => 'Succeeded', 'processedEmails' => count($rows), 'summary' => $summary];
} elseif ($path === '/verify/bulk/job-1/result') {
    $answer = ['results' => $rows, 'summary' => $summary];
} elseif ($path === '/credits') {
    $answer = ['remaining' => 42];
} else {
    http_response_code(404);
    $answer = ['error' => 'not found: ' . $path];
}
header('Content-Type: application/json');
echo json_encode($answer);
