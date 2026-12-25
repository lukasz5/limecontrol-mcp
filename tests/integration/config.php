<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copied only into a freshly extracted, disposable LimeSurvey tree by run.py.
return [
    'components' => [
        'db' => [
            'connectionString' => getenv('LCMCP_DSN'),
            'emulatePrepare' => true,
            'username' => getenv('LCMCP_DB_USER'),
            'password' => (string)getenv('LCMCP_DB_PASSWORD'),
            'charset' => strpos((string)getenv('LCMCP_DSN'), 'pgsql:') === 0 ? 'utf8' : (getenv('LCMCP_DB_CHARSET') ?: 'utf8mb4'),
            'tablePrefix' => getenv('LCMCP_TABLE_PREFIX'),
        ],
        'session' => [
            'sessionName' => 'LS-LCMCP-TEST',
            'class' => 'application.core.web.DbHttpSession',
            'connectionID' => 'db',
            'sessionTableName' => '{{sessions}}',
        ],
        'urlManager' => ['urlFormat' => 'path', 'rules' => [], 'showScriptName' => true],
    ],
    'config' => ['debug' => 0, 'debugsql' => 0, 'RPCInterface' => 'json', 'updatable' => false],
];
