<?php
// tests/far.php: the thirteen systems, played by this file after their own descriptions. Each one keeps what it was told, and refuses what the real one refuses.
use Illuminate\Http\Client\{ConnectionException, Request as Sent};
use Illuminate\Support\Facades\Http;

final class Far
{
    public array $log = [];
    /** '' | off | html | busy | lost: does it, but the answer never arrives | after:N: the N-th call from now is lost */
    public string $trouble = '';
    public array $acc = [], $dom = [], $box = [], $ali = [], $dkim = [], $key = [], $bucket = [], $pol = [], $peer = [], $prof = [], $ts = [], $tok = [], $jf = [], $grp = [], $site = [], $sys = [];
    public int $n = 100;

    public function __invoke(Sent $q)
    {
        $u = parse_url($q->url()); parse_str($u['query'] ?? '', $ask);
        $at = $q->method().' '.$u['path']; $this->log[] = [$at, $q->data(), $q];
        if ($this->trouble === 'off') { throw new ConnectionException('cURL error 7: Failed to connect (see https://curl.se)'); }
        if ($this->trouble === 'cert') { throw new ConnectionException('cURL error 60: SSL certificate problem (see https://curl.se)'); }
        if ($this->trouble === 'html') { return Http::response('<html>Welcome</html>', 200); }
        if ($this->trouble === 'busy') { return Http::response('later', 503); }
        $said = $this->{explode('.', $u['host'])[0]}($q, $q->method(), $u['path'], $ask, $q->data());
        if (preg_match('/^lost(?::(.+))?$/', $this->trouble, $m) && (! isset($m[1]) || str_contains($at.json_encode($q->data()), $m[1]))) { $this->trouble = ''; throw new ConnectionException('cURL error 28: Operation timed out'); }
        return $said;
    }
    public function did(string $part): int { return count(array_filter($this->log, fn ($l) => str_contains($l[0].' '.json_encode($l[1], JSON_UNESCAPED_SLASHES), $part))); }
    private function basic(Sent $q, string $u, string $w): bool { return $q->header('Authorization')[0] === 'Basic '.base64_encode("$u:$w"); }

    private function cpanel(Sent $q, string $how, string $path, array $ask, array $d)
    {
        if (($q->header('Authorization')[0] ?? '') !== 'whm root:goodkey') { return Http::response(['cpanelresult' => ['error' => 'Access denied']], 403); }
        $fn = basename($path); $yes = fn ($x = null) => Http::response(['metadata' => ['result' => 1, 'version' => 1, 'command' => $fn, 'reason' => 'OK'], 'data' => $x]); $no = fn ($w) => Http::response(['metadata' => ['result' => 0, 'reason' => $w, 'command' => $fn]]);
        if ((string) ($d['api.version'] ?? '') !== '1') { return $no('api.version'); }
        $a = &$this->acc[$d['user'] ?? $d['username'] ?? ''];
        if (in_array($fn, ['accountsummary', 'suspendacct', 'unsuspendacct', 'removeacct', 'changepackage', 'passwd', 'create_user_session'], true) && ! $a) { return $no('Account does not exist.'); }
        switch ($fn) {
            case 'listpkgs': return $yes(['pkg' => [['name' => 'small', 'QUOTA' => '1000'], ['name' => 'large']]]);
            case 'version': return $yes(['version' => '11.126.0.4']);
            case 'accountsummary': return $yes(['acct' => [['user' => $d['user'], 'plan' => $a['plan'], 'domain' => $a['domain'], 'ip' => '203.0.113.9', 'diskused' => '14M', 'disklimit' => $a['plan'] === 'large' ? 'unlimited' : '1000M', 'suspended' => $a['off'] ? 1 : 0]]]);
            case 'createacct': if ($a) { return $no('Sorry, the user already exists'); } if (! preg_match('/^[a-z][a-z0-9]{1,15}$/', $d['username'])) { return $no('bad name'); } $a = ['plan' => $d['plan'], 'domain' => $d['domain'], 'word' => $d['password'], 'mail' => $d['contactemail'], 'off' => false]; return $yes(['nameserver' => 'ns1']);
            case 'suspendacct': $a['off'] = true; return $yes(); case 'unsuspendacct': $a['off'] = false; return $yes();
            case 'removeacct': unset($a, $this->acc[$d['username']]); return $yes();
            case 'changepackage': $a['plan'] = $d['pkg']; return $yes(); case 'passwd': $a['word'] = $d['password']; return $yes();
            case 'showbw': return $yes(['acct' => [['user' => trim($d['search'], '^$'), 'totalbytes' => 5242880, 'limit' => 0]]]);
            case 'create_user_session': return $yes(['url' => 'https://cpanel.test:2083/cpsess1/login/?session='.$d['user'], 'expires' => time() + 60]);
        }
        return $no("Unknown app $fn");
    }

    private function hestia(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $end = fn (int $c, $x = '') => Http::response($x, 200, ['Hestia-Exit-Code' => (string) $c]);
        if (($d['access_key'] ?? '') !== 'ak' || ($d['secret_key'] ?? '') !== 'goodkey') { return $end(9, 'Error: wrong key'); }
        $a = [$d['arg1'] ?? '', $d['arg2'] ?? '', $d['arg3'] ?? '', $d['arg4'] ?? '', $d['arg5'] ?? '']; $u = &$this->acc[$a[0]];
        if ($d['cmd'] === 'v-list-user-packages') { return $end(0, ['default' => ['DISK_QUOTA' => '10240'], 'big' => []]); }
        if ($d['cmd'] === 'v-add-user') { if ($u) { return $end(4, 'Error: user exists'); } $u = ['word' => $a[1], 'mail' => $a[2], 'plan' => $a[3], 'off' => false, 'dom' => []]; return $end(0); }
        if (! $u) { unset($this->acc[$a[0]]); return $end(3, "Error: user $a[0] doesn't exist"); }
        switch ($d['cmd']) {
            case 'v-list-user': return $end(0, [$a[0] => ['PACKAGE' => $u['plan'], 'DISK_QUOTA' => $u['plan'] === 'big' ? 'unlimited' : '10240', 'U_DISK' => '512', 'BANDWIDTH' => 'unlimited', 'U_BANDWIDTH' => '3', 'WEB_DOMAINS' => '5', 'U_WEB_DOMAINS' => (string) count($u['dom']), 'MAIL_ACCOUNTS' => '10', 'U_MAIL_ACCOUNTS' => '0', 'DATABASES' => 'unlimited', 'U_DATABASES' => '2', 'SUSPENDED' => $u['off'] ? 'yes' : 'no']]);
            case 'v-add-domain': if (in_array($a[1], $u['dom'], true)) { return $end(4, 'Error: domain exists'); } $u['dom'][] = $a[1]; return $end(0);
            case 'v-change-user-package': $u['plan'] = $a[1]; return $end(0); case 'v-change-user-password': $u['word'] = $a[1]; return $end(0);
            case 'v-suspend-user': if ($u['off']) { return $end(5, 'suspended'); } $u['off'] = true; return $end(0); case 'v-unsuspend-user': if (! $u['off']) { return $end(6, 'free'); } $u['off'] = false; return $end(0);
            case 'v-delete-user': unset($u, $this->acc[$a[0]]); return $end(0);
        }
        return $end(2, 'Error: unknown');
    }

    private function cyber(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $fn = basename($path); $r = fn (array $x) => Http::response($x);
        if (($d['adminUser'] ?? '') !== 'shop' || ($d['adminPass'] ?? '') !== 'goodkey') { return $r(['verifyConn' => 0, 'status' => 0, 'createWebSiteStatus' => 0, 'error_message' => 'Could not authorize access to API']); }
        $s = $d['websiteName'] ?? $d['domainName'] ?? '';
        switch ($fn) {
            case 'verifyConn': return $r(['verifyConn' => 1]); case 'listPackage': return $r(['Default', 'Gold']);
            case 'getUserInfo': return $r(isset($this->acc[$d['username']]) ? ['status' => 1, 'userID' => 3] : ['status' => 0, 'error_message' => 'User does not exists.']);
            case 'createWebsite': if (isset($this->site[$s])) { return $r(['createWebSiteStatus' => 0, 'error_message' => 'This website already exists.']); } $this->acc[$d['websiteOwner']] ??= ['word' => $d['ownerPassword']]; if ($this->sys['half'] ?? false) { unset($this->sys['half']); return $r(['createWebSiteStatus' => 0, 'error_message' => 'lost']); } $this->site[$s] = ['plan' => $d['packageName'], 'php' => $d['phpSelection'], 'off' => false]; return $r(['createWebSiteStatus' => 1, 'error_message' => 'None']);
            case 'submitWebsiteStatus': $this->site[$s]['off'] = $d['state'] === 'Suspend'; return $r(['websiteStatus' => 1]); case 'changePackageAPI': $this->site[$s]['plan'] = $d['packageName']; return $r(['changePackage' => 1]);
            case 'deleteWebsite': if (! isset($this->site[$s])) { return $r(['websiteDeleteStatus' => 0, 'error_message' => 'Websites matching query does not exist.']); } unset($this->site[$s]); return $r(['websiteDeleteStatus' => 1]);
            case 'submitUserDeletion': if (! ($this->sys['keep'] ?? false)) { unset($this->acc[$d['accountUsername']]); } return $r(['deleteStatus' => 1, 'error_message' => 'None']); case 'changeUserPassAPI': $this->acc[$d['websiteOwner']]['word'] = $d['ownerPassword']; return $r(['changeStatus' => 1]);
        }
        return Http::response('', 404);
    }

    private function froxlor(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $yes = fn ($x) => Http::response(['data' => $x]); $no = fn (string $w, int $c) => Http::response(['message' => $w], $c); $p = (array) $d['params'];
        if (! $this->basic($q, 'ak', 'goodkey')) { return $no('Invalid authorization credentials', 403); }
        $plan = ['1' => ['diskspace' => 1000, 'traffic' => 10, 'mysqls' => 2], '2' => ['diskspace' => -1, 'traffic' => 100, 'mysqls' => 9, 'emails' => 50]];
        if ($d['command'] === 'HostingPlans.listing') { return $yes(['count' => 2, 'list' => [['id' => '1', 'name' => 'Start'], ['id' => '2', 'name' => 'Pro']]]); }
        if ($d['command'] === 'HostingPlans.get') { return $yes(['id' => $p['id'], 'value' => $plan[(string) $p['id']]]); }
        if ($d['command'] === 'Domains.get') { return isset($this->dom[$p['domainname']]) ? $yes(['domain' => $p['domainname'], 'customerid' => $this->dom[$p['domainname']]]) : $no('not found', 404); }
        if ($d['command'] === 'Domains.add') { if (isset($this->dom[$p['domain']])) { return $no('The domain '.$p['domain'].' is already assigned to a customer / exists', 400); } $this->dom[$p['domain']] = (string) $p['customerid']; return $yes([]); }
        $l = $p['loginname'] ?? $p['new_loginname']; $c = &$this->acc[$l];
        if ($d['command'] === 'Customers.add') { if ($c) { return $no('loginname exists', 406); } if (! $p['name'] || ! $p['firstname']) { return $no('name missing', 400); } $c = ['customerid' => (string) ++$this->n, 'loginname' => $l, 'word' => $p['new_customer_password'], 'deactivated' => '0'] + $plan[(string) $p['hosting_plan_id']]; return $yes($c); }
        if (! $c) { unset($this->acc[$l]); return $no("Customer with loginname '$l' could not be found", 404); }
        switch ($d['command']) {
            case 'Customers.get': return $yes(['diskspace' => $c['diskspace'] < 0 ? '-1024' : (string) ($c['diskspace'] * 1024), 'diskspace_used' => '2048', 'traffic' => (string) ($c['traffic'] * 1048576), 'traffic_used' => '10', 'email_accounts' => '-1', 'email_accounts_used' => '1', 'mysqls_used' => '1'] + $c);
            case 'Customers.update': if (isset($p['new_customer_password'])) { $c['word'] = $p['new_customer_password']; } $c = array_intersect_key($p, array_flip(['deactivated', 'diskspace', 'traffic', 'mysqls', 'emails'])) + $c; return $yes($c);
            case 'Customers.delete': unset($c, $this->acc[$l]); $this->dom = []; return $yes([]);
            case 'Froxlor.generateLoginLink': return $c['deactivated'] ? $no('Cannot generate link for deactivated user', 406) : $yes(['base' => 'https://froxlor.test', 'uri' => '/index.php?action=ll&ln='.$l]);
        }
        return $no('unknown', 400);
    }

    private function mailcow(Sent $q, string $how, string $path, array $ask, array $d)
    {
        if (($q->header('X-API-Key')[0] ?? '') !== 'goodkey') { return Http::response(['type' => 'error', 'msg' => 'authentication failed'], 401); }
        $do = substr($path, 8); $yes = fn ($m = 'ok') => Http::response([['type' => 'success', 'log' => [], 'msg' => $m]]); $no = fn (...$m) => Http::response([['type' => 'danger', 'log' => [], 'msg' => $m]]);
        if ($do === 'get/status/version') { return Http::response(['version' => '2026-12']); }
        if (preg_match('~^get/domain/(.+)$~', $do, $m)) { $x = $this->dom[$m[1]] ?? null; return Http::response($x ? ['domain_name' => $m[1], 'bytes_total' => 1048576, 'max_quota_for_domain' => $x['quota'] * 1048576, 'mboxes_in_domain' => count($this->box), 'max_num_mboxes_for_domain' => $x['mailboxes'], 'aliases_in_domain' => count($this->ali), 'max_num_aliases_for_domain' => $x['aliases'], 'active' => $x['active']] : '{}'); }
        if (preg_match('~^get/dkim/(.+)$~', $do, $m)) { return Http::response(isset($this->dkim[$m[1]]) ? ['dkim_selector' => 'dkim', 'dkim_txt' => 'v=DKIM1;k=rsa;p=ABC'] : []); }
        if (str_starts_with($do, 'get/mailbox/all/')) { return Http::response(array_values($this->box) ?: '{}'); }
        if (str_starts_with($do, 'get/alias/all/')) { return Http::response(array_values(array_merge(array_map(fn ($b) => ['id' => 9000, 'domain' => $b['domain'], 'address' => $b['username'], 'goto' => $b['username']], array_values($this->box)), $this->ali)) ?: '{}'); }
        switch ($do) {
            case 'add/domain': if (isset($this->dom[$d['domain']])) { return $no('domain_exists', $d['domain']); } $this->dom[$d['domain']] = $d; return $yes(); case 'edit/domain': $this->dom[$d['items'][0]] = $d['attr'] + $this->dom[$d['items'][0]]; return $yes();
            case 'add/dkim': $this->dkim[$d['domains']] = 1; return $yes(); case 'delete/domain': if ($this->box || $this->ali) { return $no('domain_not_empty', $d[0]); } unset($this->dom[$d[0]]); return $yes();
            case 'add/mailbox': $a = $d['local_part'].'@'.$d['domain']; if ($d['password'] !== $d['password2'] || strlen($d['password']) < 6) { return $no('password_complexity'); } if (isset($this->box[$a])) { return $no('object_exists', $a); } if ($d['quota'] + array_sum(array_column($this->box, 'mib')) > $this->dom[$d['domain']]['quota']) { return $no('mailbox_quota_left_exceeded', 1); } $this->box[$a] = ['username' => $a, 'domain' => $d['domain'], 'quota' => $d['quota'] * 1048576, 'mib' => $d['quota'], 'quota_used' => 2097152, 'active' => 1, 'word' => $d['password']]; return $yes();
            case 'edit/mailbox': $this->box[$d['items'][0]]['word'] = $d['attr']['password']; return $yes(); case 'delete/mailbox': foreach ($d as $a) { unset($this->box[$a]); } return $yes();
            case 'add/alias': $this->ali[] = ['id' => ++$this->n, 'domain' => explode('@', $d['address'])[1], 'address' => $d['address'], 'goto' => $d['goto']]; return $yes(); case 'delete/alias': $this->ali = array_values(array_filter($this->ali, fn ($a) => ! in_array($a['id'], $d, false))); return $yes();
        }
        return Http::response('', 404);
    }

    private function cloud(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $r = fn (int $c, $x = [], string $m = 'OK') => Http::response(['ocs' => ['meta' => ['status' => 'x', 'statuscode' => $c, 'message' => $m], 'data' => $x]]);
        if (! $this->basic($q, 'admin', 'goodkey') || $q->header('OCS-APIRequest')[0] !== 'true') { return Http::response(['ocs' => ['meta' => ['statuscode' => 997, 'message' => 'Current user is not logged in'], 'data' => []]], 401); }
        parse_str($q->body(), $d); $p = explode('/', substr($path, 18));
        if ($p[0] === 'groups') { if ($how === 'POST') { $was = isset($this->grp[$d['groupid']]); $this->grp[$d['groupid']] = 1; return $r($was ? 102 : 100); } return $r(100, ['groups' => array_keys($this->grp)]); }
        if ($how === 'POST') { if (isset($this->acc[$d['userid']])) { return $r(102, [], 'User already exists'); } foreach ($d['groups'] ?? [] as $g) { if (! isset($this->grp[$g])) { return $r(104, [], 'group does not exist'); } } $this->acc[$d['userid']] = $d + ['on' => true]; return $r(100); }
        $u = &$this->acc[$p[1]]; if (! $u) { unset($this->acc[$p[1]]); return $r(404, [], 'User does not exist'); }
        if (isset($p[2])) { $u['on'] = $p[2] === 'enable'; return $r(100); }
        if ($how === 'DELETE') { unset($u, $this->acc[$p[1]]); return $r(100); }
        if ($how === 'PUT') { $u[$d['key']] = $d['value']; return $r(100); }
        return $r(100, ['id' => $p[1], 'enabled' => $u['on'], 'quota' => ['used' => 1000000, 'quota' => (int) $u['quota'] * 1073741824]]);
    }

    private function garage(Sent $q, string $how, string $path, array $ask, array $d)
    {
        if (($q->header('Authorization')[0] ?? '') !== 'Bearer goodkey') { return Http::response(['code' => 'AccessDenied', 'message' => 'Forbidden: Invalid bearer token'], 403); }
        $fn = basename($path); $no = fn (int $c, string $m) => Http::response(['code' => 'x', 'message' => $m], $c); $show = fn (string $i) => ['id' => $i, 'globalAliases' => [$this->bucket[$i]['name']], 'bytes' => $this->bucket[$i]['bytes'] ?? 0, 'objects' => 0, 'quotas' => ['maxSize' => $this->bucket[$i]['max'] ?? null, 'maxObjects' => null]];
        switch ($fn) {
            case 'ListKeys': return Http::response(array_map(fn ($i, $k) => ['id' => $i, 'name' => $k['name'], 'expired' => false], array_keys($this->key), $this->key));
            case 'CreateKey': $i = 'GK'.++$this->n; $this->key[$i] = ['name' => $d['name'], 'secret' => "sec$this->n", 'over' => null]; return Http::response(['accessKeyId' => $i, 'name' => $d['name'], 'secretAccessKey' => $this->key[$i]['secret'], 'buckets' => []]);
            case 'GetKeyInfo': if (! isset($this->key[$ask['id']])) { return $no(404, 'no key'); } $all = []; foreach ($this->bucket as $i => $b) { if (in_array($ask['id'], $b['may'] ?? [], true)) { $all[] = ['id' => $i, 'globalAliases' => [$b['name']]]; } } return Http::response(['accessKeyId' => $ask['id'], 'name' => $this->key[$ask['id']]['name'], 'secretAccessKey' => ($ask['showSecretKey'] ?? '') === 'true' ? $this->key[$ask['id']]['secret'] : null, 'buckets' => $all]);
            case 'UpdateKey': $this->key[$ask['id']]['over'] = $d['expiration'] ?? null; return Http::response([]); case 'DeleteKey': unset($this->key[$ask['id']]); return Http::response('null');
            case 'CreateBucket': foreach ($this->bucket as $b) { if ($b['name'] === $d['globalAlias']) { return $no(409, 'Bucket already exists'); } } $i = 'b'.++$this->n; $this->bucket[$i] = ['name' => $d['globalAlias'], 'may' => []]; return Http::response($show($i)); case 'GetBucketInfo': return Http::response($show($ask['id']));
            case 'UpdateBucket': $this->bucket[$ask['id']]['max'] = $d['quotas']['maxSize']; return Http::response([]); case 'AllowBucketKey': $this->bucket[$d['bucketId']]['may'][] = $d['accessKeyId']; return Http::response([]);
            case 'DeleteBucket': if ($this->bucket[$ask['id']]['files'] ?? []) { return $no(400, 'Bucket is not empty'); } unset($this->bucket[$ask['id']]); return Http::response('null');
        }
        return $no(404, 'unknown');
    }

    /** Checks the signature on its own: made anew from what really arrived. */
    private function signed(Sent $q, string $secret, string $region): bool
    {
        $u = parse_url($q->url()); if (! preg_match('~Credential=([^/]+)/(\d{8})/([^/]+)/s3/aws4_request, SignedHeaders=([^,]+), Signature=(\w+)~', $q->header('Authorization')[0] ?? '', $m) || $m[3] !== $region) { return false; }
        $head = ''; foreach (explode(';', $m[4]) as $h) { $head .= $h.':'.($h === 'host' ? $u['host'].(isset($u['port']) ? ":{$u['port']}" : '') : $q->header($h)[0])."\n"; }
        $qs = []; foreach (array_filter(explode('&', $u['query'] ?? ''), 'strlen') as $p) { [$k, $v] = explode('=', $p, 2) + [1 => '']; $qs[] = rawurlencode(rawurldecode($k)).'='.rawurlencode(rawurldecode($v)); } sort($qs);
        $c = $q->method()."\n".$u['path']."\n".implode('&', $qs)."\n$head\n$m[4]\n".hash('sha256', $q->body());
        $k = 'AWS4'.$secret; foreach ([$m[2], $region, 's3', 'aws4_request'] as $p) { $k = hash_hmac('sha256', $p, $k, true); }
        return hash_equals(hash_hmac('sha256', "AWS4-HMAC-SHA256\n".$q->header('x-amz-date')[0]."\n$m[2]/$region/s3/aws4_request\n".hash('sha256', $c), $k), $m[5]);
    }
    private function content(Sent $q, string $how, array &$b, array $ask)
    {
        if ($how === 'GET') { $x = isset($ask['versions']) ? 'Version' : 'Contents'; return Http::response('<?xml version="1.0"?><R xmlns="http://s3.amazonaws.com/doc/2006-03-01/">'.implode('', array_map(fn ($f) => "<$x><Key>".htmlspecialchars($f)."</Key><VersionId>v1</VersionId></$x>", array_slice($b['files'] ?? [], 0, 2))).'</R>'); }
        if (base64_encode(md5($q->body(), true)) !== $q->header('content-md5')[0]) { return Http::response('<Error/>', 400); }
        foreach (simplexml_load_string($q->body())->Object as $o) { $b['files'] = array_values(array_diff($b['files'], [(string) $o->Key])); } return Http::response('<DeleteResult/>');
    }
    private function s3g(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $k = array_values($this->key)[0]; if (! $this->signed($q, $k['secret'], 'garage') || $k['over']) { return Http::response('<Error><Message>Forbidden</Message></Error>', 403); }
        foreach ($this->bucket as &$b) { if ($b['name'] === trim($path, '/')) { return $this->content($q, $how, $b, $ask); } } return Http::response('', 404);
    }
    private function rustfs(Sent $q, string $how, string $path, array $ask, array $d)
    {
        if (! $this->signed($q, 'goodkey', 'us-east-1')) { return Http::response('<Error><Code>SignatureDoesNotMatch</Code><Message>The signature is wrong</Message></Error>', 403); }
        $b = json_decode($q->body(), true) ?? []; if (! str_starts_with($path, '/rustfs/admin/v3/')) {
            $n = trim($path, '/'); if ($n === '') { return Http::response('<?xml version="1.0"?><ListAllMyBucketsResult xmlns="http://s3.amazonaws.com/doc/2006-03-01/"><Buckets>'.implode('', array_map(fn ($x) => "<Bucket><Name>$x</Name></Bucket>", array_keys($this->bucket))).'</Buckets></ListAllMyBucketsResult>'); }
            if ($how === 'PUT') { $this->bucket[$n] = ['files' => []]; return Http::response(''); } if (! isset($this->bucket[$n])) { return Http::response('', 404); }
            if ($how === 'DELETE') { if ($this->bucket[$n]['files']) { return Http::response('<Error><Message>The bucket is not empty</Message></Error>', 409); } unset($this->bucket[$n]); return Http::response('', 204); }
            return $this->content($q, $how, $this->bucket[$n], $ask);
        }
        $p = explode('/', substr($path, 17));
        switch ("$how $p[0]") {
            case 'GET list-users': if (in_array(null, $this->acc, true)) { throw new Exception(json_encode([$this->acc, array_column($this->log, 0)])); } return Http::response($this->acc ? array_map(fn ($a) => ['status' => $a['status']], $this->acc) : '{}'); case 'PUT add-user': $this->acc[$ask['accessKey']] = $b; return Http::response(''); case 'PUT set-user-status': $this->acc[$ask['accessKey']]['status'] = $ask['status']; return Http::response(''); case 'DELETE remove-user': unset($this->acc[$ask['accessKey']]); return Http::response('');
            case 'PUT add-canned-policy': $this->pol[$ask['name']] = $b; return Http::response(''); case 'PUT set-user-or-group-policy': $this->acc[$ask['userOrGroup']]['policy'] = $ask['policyName']; return Http::response(''); case 'DELETE remove-canned-policy': unset($this->pol[$ask['name']]); return Http::response('');
            case 'PUT quota': $this->bucket[$p[1]]['max'] = $b['quota']; return Http::response(['quota' => 1]); case 'GET quota-stats': return Http::response(['bucket' => $p[1], 'quota_limit' => $this->bucket[$p[1]]['max'] ?? null, 'current_usage' => 1000]);
        }
        return Http::response('', 404);
    }

    private function wg(Sent $q, string $how, string $path, array $ask, array $d)
    {
        if (! $this->basic($q, 'admin', 'goodkey')) { return Http::response(['message' => 'Unauthorized'], 401); } if ($how !== 'GET' && ! preg_match('~^https?://wg\.test(:\d+)?$~', $q->header('Origin')[0] ?? '')) { return Http::response(['message' => 'Origin'], 403); }
        $p = explode('/', trim($path, '/'));
        if (! isset($p[2])) {
            if ($how === 'POST') { $this->peer[++$this->n] = ['id' => $this->n, 'name' => $d['name'], 'enabled' => true, 'transferRx' => 100, 'transferTx' => 50, 'latestHandshakeAt' => null]; return Http::response(['success' => true, 'clientId' => $this->n]); }
            if ($this->sys['old'] ?? false) { return Http::response(array_values($this->peer)); } $f = array_values(array_filter($this->peer, fn ($c) => str_contains(strtolower($c['name']), $ask['filter'] ?? ''))); return Http::response(['clients' => array_slice($f, ($ask['page'] ?? 1) * ($ask['pageSize'] ?? 25) - ($ask['pageSize'] ?? 25), $ask['pageSize'] ?? 25), 'total' => count($f)]);
        }
        $i = (int) $p[2]; if (! isset($this->peer[$i])) { return Http::response(['message' => 'not found'], 404); }
        if ($how === 'DELETE') { unset($this->peer[$i]); return Http::response(['success' => true]); }
        if ($p[3] === 'configuration') { return Http::response("[Interface]\nPrivateKey = abc\nAddress = 10.8.0.2/32\n\n[Peer]\nEndpoint = wg.test:51820\n"); }
        $this->peer[$i]['enabled'] = $p[3] === 'enable'; return Http::response(['success' => true]);
    }

    private function ovpn(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $p = substr($path, 5); if ($p === 'auth/login/userpassword') { return $d['password'] === 'goodkey' && $d['request_admin'] === true ? Http::response(['auth_token' => 'T1']) : Http::response(['message' => 'Authentication failed'], 401); }
        if (($q->header('X-OpenVPN-As-AuthToken')[0] ?? '') !== 'T1') { return Http::response(['message' => 'no token'], 401); }
        if (preg_match('~^profiles/delete/(.+)$~', $p, $m)) { unset($this->prof[$m[1]]); return Http::response(['message' => 'deleted']); }
        switch ($p) {
            case 'users/list': $all = []; foreach ($this->acc as $n => $a) { if (! isset($d['users']) || in_array($n, $d['users'], true)) { $all[] = ['name' => $n, 'deny' => ['value' => $a['deny'] ?? false, 'inherited' => ! isset($a['deny'])]]; } } return Http::response(['total' => count($all), 'profiles' => $all]);
            case 'users/create': if (isset($this->acc[$d['name']])) { return Http::response(['message' => 'exists'], 400); } $this->acc[$d['name']] = $d; return Http::response('', 201); case 'users/delete': foreach ($d['users'] as $u) { unset($this->acc[$u]); } return Http::response('', 204);
            case 'userprop/set': foreach ($d as $x) { if (! isset($this->acc[$x['name']])) { return Http::response(['message' => 'user or group does not exist'], 404); } foreach ($x as $k => $v) { if (in_array($k, ['deny', 'autologin'], true) && ! is_bool($v)) { return Http::response(['detail' => 'type'], 400); } } $this->acc[$x['name']] = $x + $this->acc[$x['name']]; } return Http::response('');
            case 'auth/password/change': if (strlen($d['new_password']) < 8 || ! preg_match('/[^a-zA-Z0-9]/', $d['new_password'])) { return Http::response(['message' => 'weak'], 403); } $this->acc[$d['username']]['word'] = $d['new_password']; return Http::response(['detail' => 'ok']); case 'vpn/client/disconnect': return Http::response(['reason' => '']);
            case 'profiles/create': $this->prof[(string) ++$this->n] = ['serial' => (string) $this->n, 'username' => $d['username'], 'comment' => $d['comment'], 'profile_type' => $d['profile_type'], 'last_used' => null]; return Http::response("client\ndev tun\nremote ovpn.test 1194 udp\n<ca>x</ca>\n", 201, ['Content-Type' => 'application/x-openvpn-profile']); case 'profiles/list': return Http::response(['total' => 1, 'profiles' => array_values(array_filter($this->prof, fn ($x) => str_contains($x['username'], $d['filters']['username']['value'])))]);
        }
        return Http::response('', 404);
    }

    private function ts(Sent $q, string $how, string $path, array $ask, array $d)
    {
        $r = fn (int $c, array $b = [], string $m = 'ok') => Http::response(array_filter(['body' => $b ?: null, 'status' => ['code' => $c, 'message' => $m]])); if (($q->header('x-api-key')[0] ?? '') !== 'goodkey') { return $r(5122, [], 'invalid apikey'); }
        $p = explode('/', trim($path, '/')); $sid = isset($p[1]) ? (int) $p[0] : (int) ($ask['sid'] ?? 0); $fn = end($p); $s = &$this->ts[$sid];
        if ($sid && ! $s) { unset($this->ts[$sid]); return $r(1024, [], 'invalid serverID'); }
        switch ($fn) {
            case 'version': unset($this->ts[0]); return $r(0, [['version' => '6.0.0']]); case 'serverlist': unset($this->ts[0]); return $this->ts ? $r(0, array_values(array_map(fn ($i, $s) => ['virtualserver_id' => (string) $i, 'virtualserver_port' => (string) $s['port'], 'virtualserver_name' => $s['name'], 'virtualserver_status' => $s['on'] ? 'online' : 'offline', 'virtualserver_clientsonline' => '3', 'virtualserver_queryclientsonline' => '1', 'virtualserver_uptime' => '3600'], array_keys($this->ts), $this->ts))) : $r(1281, [], 'database empty result set');
            case 'servercreate': unset($this->ts[0]); $i = ++$this->n; $this->ts[$i] = ['name' => $ask['virtualserver_name'], 'slots' => (int) $ask['virtualserver_maxclients'], 'port' => 9000 + $i, 'on' => true, 'tok' => []]; return $r(0, [['sid' => (string) $i, 'token' => 'first', 'virtualserver_port' => (string) (9000 + $i)]]);
            case 'serverstart': if ($s['on']) { return $r(1035, [], 'server is running'); } $s['on'] = true; return $r(0); case 'serverstop': if (! $s['on']) { return $r(1033, [], 'server is not running'); } $s['on'] = false; return $r(0); case 'serverdelete': if ($s['on']) { return $r(1035, [], 'running'); } unset($s, $this->ts[$sid]); return $r(0);
            case 'serveredit': if (! $s['on']) { return $r(1033, [], 'server is not running'); } $s['slots'] = (int) $ask['virtualserver_maxclients']; return $r(0); case 'servergrouplist': return $r(0, [['sgid' => '6', 'name' => 'Server Admin', 'type' => '1', 'n_modifyp' => '75'], ['sgid' => '2', 'type' => '0', 'n_modifyp' => '100'], ['sgid' => '8', 'type' => '1', 'n_modifyp' => '0']]);
            case 'privilegekeylist': return $s['tok'] ? $r(0, array_map(fn ($t) => ['token' => $t, 'token_created' => '1767225600'], array_values($s['tok']))) : $r(1281); case 'privilegekeyadd': if ($ask['tokenid1'] !== '6') { return $r(2560, [], 'invalid group'); } $s['tok'][] = $t = 'Tok+'.++$this->n; return $r(0, [['token' => $t]]); case 'privilegekeydelete': $s['tok'] = array_values(array_diff($s['tok'], [$ask['token']])); return $r(0);
        }
        return $r(256, [], 'command not found');
    }

    private function jelly(Sent $q, string $how, string $path, array $ask, array $d)
    {
        if (($q->header('Authorization')[0] ?? '') !== 'MediaBrowser Token="goodkey"') { return Http::response('', 401); } $p = explode('/', trim($path, '/'));
        if ($path === '/System/Info') { return Http::response(['Version' => '10.11.4']); } if ($path === '/Library/MediaFolders') { return Http::response(['Items' => [['Id' => 'f1', 'Name' => 'Films'], ['Id' => 'f2', 'Name' => 'Music']]]); } if ($path === '/Sessions') { return Http::response($this->jf ? [['UserId' => array_key_first($this->jf), 'NowPlayingItem' => ['Name' => 'x']], ['UserId' => 'other', 'NowPlayingItem' => ['Name' => 'y']], ['UserId' => array_key_first($this->jf)]] : []); }
        if ($path === '/Users') { return Http::response(array_values($this->jf)); } if ($path === '/Users/New') { $i = 'u'.++$this->n; $this->jf[$i] = ['Id' => $i, 'Name' => $d['Name'], 'word' => $d['Password'], 'Policy' => ['IsDisabled' => false, 'AuthenticationProviderId' => 'A', 'PasswordResetProviderId' => 'P', 'SyncPlayAccess' => 'CreateAndJoinGroups']]; return Http::response($this->jf[$i]); }
        if ($path === '/Users/Password') { $this->jf[$ask['userId']]['word'] = $d['NewPw']; return Http::response('', 204); } if (! isset($this->jf[$p[1]])) { return Http::response('User not found', 404); }
        if ($how === 'DELETE') { unset($this->jf[$p[1]]); return Http::response('', 204); } if (($p[2] ?? '') === 'Policy') { if (empty($d['AuthenticationProviderId']) || empty($d['PasswordResetProviderId'])) { return Http::response('required', 400); } $this->jf[$p[1]]['Policy'] = $d; return Http::response('', 204); }
        return Http::response($this->jf[$p[1]]);
    }

    /** CloudPanel: a command line. @return array{0: int, 1: string} */
    public function shell(string $line): array
    {
        $this->log[] = ["SSH $line", [], null]; if ($this->trouble === 'off') { throw new Paymenter\Extensions\Servers\BloxentHosting\Unsure('off'); }
        $o = []; preg_match_all("/--(\w+)='([^']*)'/", $line, $m, PREG_SET_ORDER); foreach ($m as $x) { $o[$x[1]] = $x[2]; }
        if (preg_match("/^id -u '(\w+)'/", $line, $m)) { return [0, isset($this->acc[$m[1]]) ? "yes\n" : "no\n"]; }
        if (str_starts_with($line, 'clpctl site:add:')) { if (isset($this->site[$o['domainName']])) { return [1, 'This value already exists.']; } $this->site[$o['domainName']] = ['on' => true, 'user' => $o['siteUser'], 'kind' => $line]; $this->acc[$o['siteUser']] = $o['siteUserPassword']; return [0, 'Site has been added.']; }
        if (str_starts_with($line, 'clpctl site:delete')) { $u = $this->site[$o['domainName']]['user']; unset($this->site[$o['domainName']], $this->acc[$u]); return [0, 'ok']; }
        if ($line === 'clpctl user:list') { return [0, "+--+\n| User Name | Role |\n".implode('', array_map(fn ($u) => "| $u | User |\n", array_keys($this->sys['clp'] ?? [])))]; }
        if (str_starts_with($line, 'clpctl user:add')) { $this->sys['clp'][$o['userName']] = $o['password']; return [0, 'ok']; } if (str_starts_with($line, 'clpctl user:delete')) { unset($this->sys['clp'][$o['userName']]); return [0, 'ok']; } if (str_starts_with($line, 'clpctl user:reset:password')) { $this->sys['clp'][$o['userName']] = $o['password']; return [0, 'ok']; }
        if (preg_match('~mv \'/etc/nginx/sites-enabled/([\w.-]+)\.conf\'~', $line, $m)) { $this->site[$m[1]]['on'] = false; return [0, '']; } if (preg_match('~mv \'/root/bloxent-held/([\w.-]+)\.conf\'~', $line, $m)) { if (isset($this->site[$m[1]])) { $this->site[$m[1]]['on'] = true; } return [0, '']; }
        if (preg_match("/^usermod (-L|-U) .*'(\w+)'$/", $line, $m)) { $this->sys['lock'][$m[2]] = $m[1] === '-L'; return [0, '']; } if (preg_match("/^echo '(\w+):([^']+)' \| chpasswd$/", $line, $m)) { $this->acc[$m[1]] = $m[2]; return [0, '']; }
        if (str_contains($line, 'du -sk')) { return [0, "2048\n"]; }
        return [127, "clpctl: command not found $line"];
    }
}
