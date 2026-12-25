<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Protocol, privacy rules, statistics and translations without LimeSurvey.
foreach (['Protocol', 'Fields', 'Stats', 'Drafts'] as $file) {
    require __DIR__ . '/../LimeControlMcp/src/' . $file . '.php';
}
$checks = 0;
function same($expected, $actual, $label)
{
    global $checks;
    $checks++;
    if ($expected !== $actual) {
        fwrite(STDERR, "FAILED $label\nexpected " . var_export($expected, true) . "\nactual   " . var_export($actual, true) . "\n");
        exit(1);
    }
}
final class FakeTools
{
    public function definitions()
    {
        return [['name' => 'echo', 'inputSchema' => ['type' => 'object']]];
    }
    public function call($name, array $arguments)
    {
        if (isset($arguments['fail'])) {
            throw new LcmcpToolError('bad value');
        }
        return ['got' => $arguments];
    }
}
$server = new LcmcpProtocol(new FakeTools(), '9.9.9');
$legacy = static function ($method, $params = null, $headers = [], $id = 1) use ($server) {
    return $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method] + ($params === null ? [] : ['params' => $params])), $headers);
};
$modern = static function ($method, array $params = [], array $headers = [], $version = '2026-07-28') use ($server) {
    $params['_meta'] = ['io.modelcontextprotocol/protocolVersion' => $version, 'io.modelcontextprotocol/clientCapabilities' => new stdClass()];
    $headers += ['mcp-protocol-version' => $version, 'mcp-method' => $method] + (isset($params['name']) ? ['mcp-name' => $params['name']] : []);
    return $server->handle(json_encode(['jsonrpc' => '2.0', 'id' => 'a', 'method' => $method, 'params' => $params]), $headers);
};
// Clients with the initialize handshake
foreach (['2025-11-25' => '2025-11-25', '2025-06-18' => '2025-06-18', '2024-11-05' => '2025-11-25'] as $wanted => $given) {
    same($given, $legacy('initialize', ['protocolVersion' => $wanted, 'capabilities' => new stdClass()])['body']['result']['protocolVersion'], "initialize $wanted");
}
same(202, $server->handle('{"jsonrpc":"2.0","method":"notifications/initialized"}', [])['status'], 'notification');
same('{"jsonrpc":"2.0","id":1,"result":{}}', LcmcpProtocol::json($legacy('ping')['body']), 'ping');
same(['tools'], array_keys($legacy('tools/list', null, ['mcp-protocol-version' => '2025-11-25'])['body']['result']), 'legacy list');
$call = $legacy('tools/call', ['name' => 'echo', 'arguments' => ['a' => 1]])['body']['result'];
same([['a' => 1], false, '{"got":{"a":1}}'], [$call['structuredContent']['got'], $call['isError'], $call['content'][0]['text']], 'legacy call');
same(true, $legacy('tools/call', ['name' => 'echo', 'arguments' => ['fail' => 1]])['body']['result']['isError'], 'tool error');
same(-32602, $legacy('tools/call', ['name' => 'nope'])['body']['error']['code'], 'unknown tool');
same(-32602, $legacy('tools/call', ['name' => 'echo', 'arguments' => [1, 2]])['body']['error']['code'], 'arguments as a list');
same(-32601, $legacy('resources/list')['body']['error']['code'], 'unknown method');
// Stateless revision
$discover = $modern('server/discover')['body']['result'];
same(['complete', ['2026-07-28', '2025-11-25', '2025-06-18']], [$discover['resultType'], $discover['supportedVersions']], 'discover');
$list = $modern('tools/list')['body']['result'];
same(['complete', 'private', '9.9.9'], [$list['resultType'], $list['cacheScope'], $list['_meta']['io.modelcontextprotocol/serverInfo']['version']], 'modern list');
same(200, $modern('tools/call', ['name' => 'echo'])['status'], 'modern call');
same(200, $modern('tools/call', ['name' => 'echo'], ['mcp-name' => '=?base64?' . base64_encode('echo') . '?='])['status'], 'encoded name header');
foreach ([['mcp-name' => 'other'], ['mcp-method' => 'tools/list'], ['mcp-protocol-version' => '2025-11-25']] as $headers) {
    $reply = $modern('tools/call', ['name' => 'echo'], $headers);
    same([400, -32020], [$reply['status'], $reply['body']['error']['code']], 'header mismatch ' . key($headers));
}
$reply = $modern('tools/list', [], [], '1900-01-01');
same([400, -32022, '1900-01-01'], [$reply['status'], $reply['body']['error']['code'], $reply['body']['error']['data']['requested']], 'unsupported version');
$reply = $modern('nope/nope');
same([404, -32601], [$reply['status'], $reply['body']['error']['code']], 'modern unknown method');
$reply = $legacy('tools/list', null, ['mcp-protocol-version' => '2026-07-28']);
same([400, -32602], [$reply['status'], $reply['body']['error']['code']], 'modern header without _meta');
// Malformed input
foreach (['{' => -32700, '[]' => -32600, '"x"' => -32600, '{"jsonrpc":"2.0","id":null,"method":"ping"}' => -32600, '{"jsonrpc":"2.0","id":1}' => -32600,
    '{"jsonrpc":"2.0","id":1,"method":"ping","params":[1]}' => -32600] as $body => $code) {
    same($code, $server->handle($body, [])['body']['error']['code'], "malformed $body");
}
same(413, $server->handle(str_repeat(' ', LcmcpProtocol::MAX_BODY + 1), [])['status'], 'large body');
// Headers
same('abc', LcmcpProtocol::credential(LcmcpProtocol::headers(['HTTP_AUTHORIZATION' => 'bearer abc'])), 'bearer');
same('abc', LcmcpProtocol::credential(LcmcpProtocol::headers(['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer abc'])), 'redirected header');
same('abc', LcmcpProtocol::credential(LcmcpProtocol::headers(['HTTP_X_API_KEY' => 'abc'])), 'api key');
same('', LcmcpProtocol::credential(LcmcpProtocol::headers(['HTTP_AUTHORIZATION' => 'Basic abc'])), 'basic is refused');
foreach ([[null, 'a.eu', true], ['https://a.eu', 'a.eu', true], ['http://localhost:81', 'localhost:81', true], ['https://b.eu', 'a.eu', false], ['null', 'a.eu', false]] as [$origin, $host, $ok]) {
    same($ok, LcmcpProtocol::originAllowed($origin, $host), 'origin ' . $origin);
}
// What a column may reveal
foreach ([['L', '', 'choice'], ['L', 'other', 'text'], ['O', 'comment', 'text'], ['M', 'SQ1', 'choice'], ['M', 'otherchecked', 'choice'], ['P', 'SQ1comment', 'text'],
    ['P', 'othercomment', 'text'], ['R', '', 'none'], ['R', 1, 'choice'], ['N', '', 'number'], [':', 'a_b', 'number'], ['S', '', 'text'], ['*', '', 'text'],
    ['|', '', 'file'], ['|', 'filecount', 'file'], ['X', '', 'none'], ['D', '', 'date'], ['?', '', 'text']] as [$type, $aid, $kind]) {
    same($kind, LcmcpFields::kind(['type' => $type, 'aid' => $aid, 'encrypted' => 'N']), "kind $type $aid");
}
same('encrypted', LcmcpFields::kind(['type' => 'L', 'aid' => '', 'encrypted' => 'Y']), 'encrypted');
same('Q[A][2]', LcmcpFields::key(['title' => 'Q', 'aid' => 'A', 'scale_id' => 1]), 'key');
same([null, 'B', '', ''], [LcmcpFields::ranked(null, 1), LcmcpFields::ranked('["A","B"]', 2), LcmcpFields::ranked('["A"]', 2), LcmcpFields::ranked('', 1)], 'ranking list');
same('Ala & kot', LcmcpFields::plain("<p>Ala &amp;&nbsp;</p><script>alert(1)</script>\n<b>kot</b>"), 'plain');
// Statistics
$stats = LcmcpStats::summary('choice', [['1', '6'], ['2', '2'], ['<x>', '2'], ['', '1'], [null, '3']], [1 => 'Yes', 2 => 'No', 3 => 'Maybe'], 5);
same([10, 1, 3, 2, 60.0, 0], [$stats['answered'], $stats['empty'], $stats['not_shown'], $stats['unknown_codes'], $stats['options'][0]['percent'], $stats['options'][2]['count']], 'choice');
same(false, strpos(json_encode($stats), '<x>'), 'unknown code is not echoed');
$stats = LcmcpStats::summary('choice', [['Y', 3], ['', 4], [null, 1]], ['Y' => 'Selected', 'N' => 'Not selected'], 5, true);
same([7, 3, 4], [$stats['answered'], $stats['options'][0]['count'], $stats['options'][1]['count']], 'multiple choice');
$stats = LcmcpStats::summary('number', [['10', 1], ['2.0000', 2], ['4', 1], ['abc', 1]], [], 5);
same([4.5, 3.0, 3.7859, 2.0, 10.0, 1], [$stats['mean'], $stats['median'], $stats['standard_deviation'], $stats['minimum'], $stats['maximum'], $stats['not_numeric']], 'numbers');
same(['answered' => null, 'suppressed' => 'fewer than 5 answers'], LcmcpStats::summary('number', [['10', 4]], [], 5), 'suppressed');
same(['answered' => 2, 'empty' => 0, 'not_shown' => 0], LcmcpStats::summary('text', [['x', 2]], [], 5), 'text count');
// Drafts: what a model may store
function refused(callable $call, $label)
{
    try {
        $call();
        same('refused', 'accepted', $label);
    } catch (LcmcpToolError $error) {
        same(true, $error->getMessage() !== '', $label);
    }
}
same('a &lt;script&gt; &amp; "b"<br />c', LcmcpDrafts::text(" a <script> & \"b\"\r\nc ", 'text', 100), 'markup is escaped');
same('Ala & kot', LcmcpDrafts::title(' Ala & kot ', 'title'), 'title');
foreach (['{TOKEN:EMAIL}', "{'<b>'}", "a\x00b", "\xff", str_repeat('x', 11), 5, null, ['a']] as $i => $bad) {
    refused(static function () use ($bad) { LcmcpDrafts::text($bad, 'text', 10); }, "text $i");
}
foreach (['', '  ', 'a <b>', "a\nb", '&lt;b&gt;', '{SID}', str_repeat('x', 201)] as $i => $bad) {
    refused(static function () use ($bad) { LcmcpDrafts::title($bad, 'title'); }, "title $i");
}
same([['A1', 'Yes'], ['A2', 'No']], LcmcpDrafts::items([['code' => 'A1', 'text' => 'Yes'], ['code' => 'A2', 'text' => 'No']], 'answer_options', 5), 'items');
foreach ([[], 'x', ['a' => ['code' => 'A', 'text' => 'x']], [['code' => 'A']], [['code' => 'A', 'text' => 'x'], ['code' => 'a', 'text' => 'y']], [['code' => 'TOOLONG', 'text' => 'x']],
    [['code' => 'A"', 'text' => 'x']], [['code' => 'A', 'text' => 'x', 'z' => 1]], array_fill(0, 101, ['code' => 'A', 'text' => 'x'])] as $i => $bad) {
    refused(static function () use ($bad) { LcmcpDrafts::items($bad, 'answer_options', 5); }, "items $i");
}
foreach (['other', 'time', 'SQ1comment'] as $bad) {
    refused(static function () use ($bad) { LcmcpDrafts::items([['code' => $bad, 'text' => 'x']], 'subquestions', 20); }, "reserved $bad");
}
foreach (['' => true, 'a<br />b' => true, '<p>a</p>' => true, '<b>a</b>' => false, '<p class="x">a</p>' => false, '{NAME}' => false, '<img src="x">' => false] as $stored => $ok) {
    same($ok, LcmcpDrafts::replaceable($stored), "replaceable $stored");
}
same('Q1.NAOK == "A1" or Q1.NAOK == "-oth-"', LcmcpDrafts::relevance('Q1', ['A1', '-oth-']), 'relevance');
foreach (['1' => true, '' => true, 'Q1.NAOK == "A1" or Q1.NAOK == "-oth-"' => true, '((Q1.NAOK == "A1"))' => false, 'Q1.NAOK > 3' => false] as $stored => $ok) {
    same($ok, (bool)LcmcpDrafts::ownRelevance($stored), "own condition $stored");
}
foreach (LcmcpDrafts::definitions() as [$name, , , $properties, $required]) {
    same([true, []], [method_exists('LcmcpDrafts', lcfirst(str_replace('_', '', ucwords($name, '_')))), array_diff($required, array_keys($properties))], "definition $name");
    same(false, (bool)preg_match('/activate|delete|remove|send|participant/', $name), "harmless name $name");
}
// Translations
$english = require __DIR__ . '/../LimeControlMcp/i18n/en.php';
foreach (['pl', 'de'] as $language) {
    $table = require __DIR__ . "/../LimeControlMcp/i18n/$language.php";
    same(array_keys($english), array_keys($table), "keys $language");
    same([], array_keys(array_filter($table, static function ($text) { return trim($text) === ''; })), "empty $language");
}
echo "$checks checks passed.\n";
