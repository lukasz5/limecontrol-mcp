<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/** Access tokens. Only the SHA-256 hash of a random 256-bit token is stored. */
final class LcmcpTokens
{
    const TABLE = '{{limecontrolmcp_tokens}}';
    const LOG = '{{limecontrolmcp_log}}';
    const STRUCTURE = 1;
    const STATISTICS = 2;
    const RESPONSES = 3;
    const TEXTS = 4;
    const PER_MINUTE = 120;

    public static function ensure()
    {
        $db = App()->db;
        $table = $db->schema->getTable(self::TABLE);
        if ($table !== null && $table->getColumn('drafts') !== null && $db->schema->getTable(self::LOG) !== null) {
            return;
        }
        $db->schema->refresh();
        $names = $db->schema->getTableNames();
        if (!in_array($db->tablePrefix . 'limecontrolmcp_log', $names, true)) {
            $db->createCommand()->createTable(self::LOG, ['id' => 'pk', 'at' => 'bigint NOT NULL', 'token_id' => 'integer NOT NULL', 'token_name' => 'string(100) NOT NULL',
                'sid' => 'integer NOT NULL', 'action' => 'string(40) NOT NULL', 'detail' => 'string(255) NOT NULL']);
            $db->createCommand()->createIndex('lcmcp_log_token', self::LOG, 'token_id, at');
        }
        if (in_array($db->tablePrefix . 'limecontrolmcp_tokens', $names, true)) {
            // Version 0.1.0 had no drafts; its tokens keep reading only.
            if ($db->schema->getTable(self::TABLE, true)->getColumn('drafts') === null) {
                $db->createCommand()->addColumn(self::TABLE, 'drafts', 'integer NOT NULL DEFAULT 0');
            }
            $db->schema->refresh();
            return;
        }
        $db->createCommand()->createTable(self::TABLE, [
            'id' => 'pk',
            'name' => 'string(100) NOT NULL',
            'hash' => 'string(64) NOT NULL',
            'level' => 'integer NOT NULL',
            'surveys' => 'text NOT NULL',
            'minimum' => 'integer NOT NULL',
            'created' => 'bigint NOT NULL',
            'created_by' => 'integer NOT NULL',
            'expires' => 'bigint NOT NULL DEFAULT 0',
            'last_used' => 'bigint NOT NULL DEFAULT 0',
            'window_start' => 'bigint NOT NULL DEFAULT 0',
            'window_count' => 'integer NOT NULL DEFAULT 0',
            'drafts' => 'integer NOT NULL DEFAULT 0',
        ]);
        $db->createCommand()->createIndex('lcmcp_tokens_hash', self::TABLE, 'hash', true);
        $db->schema->refresh();
    }

    /** Returns the token itself. It cannot be read again later. */
    public static function create($name, $level, array $surveys, $minimum, $days, $uid, $drafts)
    {
        self::ensure();
        $token = 'lcmcp_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        App()->db->createCommand()->insert(self::TABLE, ['name' => $name, 'hash' => hash('sha256', $token), 'level' => (int)$level,
            'surveys' => json_encode(array_values(array_map('intval', $surveys))), 'minimum' => (int)$minimum, 'created' => time(),
            'created_by' => (int)$uid, 'expires' => $days ? time() + 86400 * (int)$days : 0, 'drafts' => $drafts ? 1 : 0]);
        return $token;
    }

    public static function all()
    {
        self::ensure();
        return array_map([self::class, 'row'], App()->db->createCommand()->select('*')->from(self::TABLE)->order('id DESC')->queryAll());
    }

    public static function revoke($id)
    {
        return App()->db->createCommand()->delete(self::TABLE, 'id=:id', [':id' => (int)$id]);
    }

    public static function authenticate($token)
    {
        if (!is_string($token) || !preg_match('/^lcmcp_[A-Za-z0-9_-]{43}$/D', $token)) {
            return null;
        }
        $row = App()->db->createCommand()->select('*')->from(self::TABLE)->where('hash=:h', [':h' => hash('sha256', $token)])->queryRow();
        if (!$row || ((int)$row['expires'] > 0 && (int)$row['expires'] <= time())) {
            return null;
        }
        return self::row($row);
    }

    /** Counts the request in one atomic statement, so parallel calls cannot pass the limit. */
    public static function allowRequest(array $token)
    {
        $now = time();
        // window_count comes first: MySQL applies assignments from left to right.
        return App()->db->createCommand('UPDATE ' . self::TABLE . ' SET window_count = CASE WHEN window_start = :a THEN window_count + 1 ELSE 1 END,'
            . ' window_start = :b, last_used = :now WHERE id = :id AND (window_start <> :c OR window_count < ' . self::PER_MINUTE . ')')
            ->execute([':a' => intdiv($now, 60), ':b' => intdiv($now, 60), ':c' => intdiv($now, 60), ':now' => $now, ':id' => $token['id']]) > 0;
    }

    /** Give the token a survey it has just created. Compares the old list, so parallel calls lose nothing. */
    public static function addSurvey($id, $sid)
    {
        $db = App()->db;
        for ($try = 0; $try < 10; $try++) {
            $old = $db->createCommand()->select('surveys')->from(self::TABLE)->where('id=:id', [':id' => (int)$id])->queryScalar();
            if ($old === false) {
                return false;
            }
            $new = json_encode(array_values(array_unique(array_merge(array_map('intval', (array)json_decode($old, true)), [(int)$sid]))));
            if ($db->createCommand()->update(self::TABLE, ['surveys' => $new], 'id=:id AND surveys=:old', [':id' => (int)$id, ':old' => $old]) > 0) {
                return true;
            }
        }
        return false;
    }

    /** Latest changes made with any token, also revoked ones. */
    public static function changes($limit)
    {
        self::ensure();
        return App()->db->createCommand()->select('*')->from(self::LOG)->order('id DESC')->limit((int)$limit)->queryAll();
    }

    /** Remove a deleted survey from every token. A token without surveys stays and reaches nothing. */
    public static function forgetSurvey($sid)
    {
        self::ensure();
        foreach (self::all() as $token) {
            if (in_array((int)$sid, $token['surveys'], true)) {
                App()->db->createCommand()->update(self::TABLE, ['surveys' => json_encode(array_values(array_diff($token['surveys'], [(int)$sid])))],
                    'id=:id', [':id' => $token['id']]);
            }
        }
    }

    private static function row(array $row)
    {
        foreach (['id', 'level', 'minimum', 'created', 'created_by', 'expires', 'last_used'] as $key) {
            $row[$key] = (int)$row[$key];
        }
        $row['surveys'] = array_map('intval', (array)json_decode((string)$row['surveys'], true));
        // Missing until ensure() has run after an update from 0.1.0.
        $row['drafts'] = (int)($row['drafts'] ?? 0) === 1 && $row['level'] < self::TEXTS;
        unset($row['hash']);
        return $row;
    }
}
