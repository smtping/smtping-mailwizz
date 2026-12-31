<?php
// The extension on the real Yii 1.1 and a real MySQL, against the fake API. Only MailWizz's own classes are replaced.
error_reporting(E_ALL & ~E_DEPRECATED);
define('MW_PATH', __DIR__);
require __DIR__ . '/helpers.php';
require __DIR__ . '/vendor/yiisoft/yii/framework/yii.php';
Yii::createWebApplication(['basePath' => __DIR__, 'components' => [
    'db' => ['connectionString' => 'mysql:host=127.0.0.1;dbname=smtping_test', 'username' => getenv('DB_USER'), 'password' => getenv('DB_PASSWORD'), 'tablePrefix' => 'mw_', 'charset' => 'utf8mb4'],
]]);

class Hooks extends CApplicationComponent { public $filters = []; public function addFilter($name, $callback, $priority) { $this->filters[$name] = $callback; } }
$hooks = new Hooks();
Yii::app()->setComponent('hooks', $hooks);

abstract class ExtensionInit
{
    public $options = [];
    public $app = 'frontend';
    public function isAppName($name) { return $this->app === $name; }
    public function getOption($k, $default = null) { return $this->options[$k] ?? $default; }
    public function setOption($k, $v) { $this->options[$k] = $v; }
    public function addUrlRules($r) {}
    public function addControllerMap($m) {}
    public function createUrl($r) { return '/backend/extensions/smtping-email-verifier/settings'; }
    public function beforeEnable() { return true; }
    public function beforeDelete() { return true; }
}
class Redirected extends RuntimeException {}
abstract class ExtensionController
{
    public $ext;
    public $html;
    public function getExtension() { return $this->ext; }
    public function setData($d) {}
    public function getData($k) { return ''; }
    public function redirect($u) { throw new Redirected($u); }
    public function render($view, $vars) { extract($vars); ob_start(); require $GLOBALS['plugin'] . "/backend/views/settings/$view.php"; $this->html = ob_get_clean(); }
}
class EmailBlacklist { public static $added = []; public static function addToBlacklist($email, $why) { self::$added[$email] = $why; } }
class Request { public $post = []; public function getIsPostRequest() { return (bool)$this->post; } public function getPost($k, $d = null) { return $this->post[$k] ?? $d; } }
class Notify
{
    public $said = [];
    public function addError($m) { $this->said[] = "error: $m"; }
    public function addSuccess($m) { $this->said[] = $m; }
    public function addInfo($m) { $this->said[] = $m; }
    public function addWarning($m) { $this->said[] = "warning: $m"; }
}
function db() { return Yii::app()->db; }
function request() { static $r; return $r = $r ?? new Request(); }
function notify() { static $n; return $n = $n ?? new Notify(); }
function t($c, $m) { return $m; }
function createUrl($r) { return '/' . $r; }

$plugin = plugin_copy(dirname(__DIR__) . '/smtping-email-verifier', getenv('API'));
require "$plugin/SmtpingEmailVerifierExt.php";
require "$plugin/backend/controllers/SmtpingEmailVerifierExtBackendSettingsController.php";
db()->createCommand('CREATE TABLE mw_list (list_id INT PRIMARY KEY, name VARCHAR(100), status VARCHAR(20))')->execute();
db()->createCommand('CREATE TABLE mw_list_subscriber (subscriber_id INT AUTO_INCREMENT PRIMARY KEY, list_id INT, email VARCHAR(190), status VARCHAR(20))')->execute();
db()->createCommand("INSERT INTO mw_list VALUES (1, 'Customers', 'active')")->execute();
foreach (['risky@corp.example', 'ok@catchall.example', 'info@catchall.example'] as $e) {
    db()->createCommand("INSERT INTO mw_list_subscriber (list_id, email, status) VALUES (1, '$e', 'confirmed')")->execute();
}

function page(ExtensionInit $ext, array $post): string
{
    $c = new SmtpingEmailVerifierExtBackendSettingsController();
    $c->ext = $ext;
    notify()->said = [];
    request()->post = $post;
    if ($post) {
        try { $c->actionIndex(); } catch (Redirected $e) {}
        return implode(' | ', notify()->said);
    }
    $c->actionIndex();
    return $c->html;
}
function ext(string $key, string $bands = 'avoid'): SmtpingEmailVerifierExt
{
    $GLOBALS['hooks']->filters = [];
    EmailBlacklist::$added = [];
    SmtpingEmailVerifierExtCache::install();
    db()->createCommand('DELETE FROM {{smtping_ev_cache}}')->execute();
    $e = new SmtpingEmailVerifierExt();
    $e->options = ['enabled' => 1, 'api_key' => $key, 'block_bands' => $bands];
    $e->run();
    return $e;
}
$blocked = function (string $email) { return call_user_func($GLOBALS['hooks']->filters['email_blacklist_is_email_blacklisted'], false, $email); };

// Today's API, default setting
$ext = ext('new');
check('a subscribe form accepts a risky address', false, $blocked('risky@corp.example'));
check('... and stores it', ['status' => 'risky', 'band' => 'judgement'], SmtpingEmailVerifierExtCache::get('risky@corp.example'));
check('... and accepts it again from the cache', false, $blocked('risky@corp.example'));
check('an invalid address on a catch-all domain is refused', true, $blocked('gone@catchall.example'));
check('a resolved valid is accepted', false, $blocked('ok@catchall.example'));
check('a verdict this version does not know is accepted', false, $blocked('later@corp.example'));
$failures = call_user_func($hooks->filters['list_import_data_bulk_check_failures'], [], ['risky@corp.example', 'any@catchall.example', 'gone@catchall.example', 'later@corp.example']);
check('an import refuses the invalid one only', ['gone@catchall.example' => 'SMTPing: invalid'], $failures);

$ext = ext('new');
check('a list job starts', 0, strpos(page($ext, ['smtping_action' => 'verify_list', 'list_id' => 1]), 'Verification started for 3 addresses'));
$said = page($ext, ['smtping_action' => 'fetch', 'job_id' => 'job-1']);
check('the results are applied with the resolved catch-alls', 'Results applied. safe: 1, judgement: 3, avoid: 1. Catch-all resolved: 1 valid, 1 invalid (already included in the counts above). Blocked addresses were added to the email blacklist.', $said);
check('only the invalid one is blacklisted', ['gone@catchall.example' => 'SMTPing: invalid'], EmailBlacklist::$added);
$html = page($ext, []);
check('the page shows the result', true, strpos($html, 'safe 1, judgement 3, avoid 1') !== false && strpos($html, 'Catch-all resolved: 1 valid, 1 invalid') !== false);
check('and the credits', true, strpos($html, '<strong>42</strong>') !== false);

// Today's API, "avoid and judgement"
$ext = ext('new', 'avoid_judgement');
check('risky is refused only when the customer blocks judgement', true, $blocked('risky@corp.example'));

// An older answer
$ext = ext('old');
check('a retired valid_catchall without a band is accepted', false, $blocked('info@catchall.example'));
page($ext, ['smtping_action' => 'verify_list', 'list_id' => 1]);
$said = page($ext, ['smtping_action' => 'fetch', 'job_id' => 'job-1']);
check('an older list says nothing about resolved catch-alls', 'Results applied. safe: 2, judgement: 1, avoid: 1. Blocked addresses were added to the email blacklist.', $said);
check('neither does the page', false, strpos(page($ext, []), 'Catch-all resolved'));
$ext->beforeDelete();

// How many times the API receives a request it answers with this code.
function received(int $code, callable $call): int
{
    @unlink(sys_get_temp_dir().'/smtping-received');
    try {
        $call('fail-'.$code);
    } catch (Exception $e) {
    }

    return strlen((string) @file_get_contents(sys_get_temp_dir().'/smtping-received'));
}
check('a list is created once after 500', 1, received(500, fn ($k) => (new SmtpingEmailVerifierExtClient($k))->createBulk(['ann@example.com'])));
check('a list is created once after 502', 1, received(502, fn ($k) => (new SmtpingEmailVerifierExtClient($k))->createBulk(['ann@example.com'])));
check('a list is created once after 504', 1, received(504, fn ($k) => (new SmtpingEmailVerifierExtClient($k))->createBulk(['ann@example.com'])));
check('it is sent again after 503: nothing was done', 4, received(503, fn ($k) => (new SmtpingEmailVerifierExtClient($k))->createBulk(['ann@example.com'])));
check('a read is sent again', 4, received(500, fn ($k) => (new SmtpingEmailVerifierExtClient($k))->getBulk('job-1')));
echo "All good\n";
