<?php
// The plugin's own files, copied with the API address turned to the fake API. Nothing else is changed.
function plugin_copy(string $from, string $api): string
{
    $to = sys_get_temp_dir() . '/smtping-test-' . getmypid();
    $changed = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS)) as $file) {
        $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($from)));
        if (preg_match('~^/(tests|vendor|\.git)(/|$)~', $rel)) {
            continue;
        }
        @mkdir(dirname($to . $rel), 0777, true);
        $text = str_replace('https://api.smtping.com/api/v1', $api, file_get_contents($file->getPathname()), $n);
        $changed += strpos($rel, 'Client.php') !== false ? $n : 0;
        file_put_contents($to . $rel, $text);
    }
    if ($changed !== 1) {
        fwrite(STDERR, "The API address was found $changed times in the client, 1 expected\n");
        exit(1);
    }
    return $to;
}

function check(string $what, $expected, $actual): void
{
    static $n = 0;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAILED: $what\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
    echo 'ok ' . ++$n . " $what\n";
}

// A warning in the plugin is a failure too.
set_error_handler(function ($no, $message, $file, $line) {
    if (!(error_reporting() & $no) || strpos($file, '/vendor/') !== false) {
        return false;
    }
    fwrite(STDERR, "FAILED: PHP says \"$message\" in $file:$line\n");
    exit(1);
});
