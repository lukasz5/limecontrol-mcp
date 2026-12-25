<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors
//
// This program is free software; you can redistribute it and/or modify it under the terms of the
// GNU General Public License as published by the Free Software Foundation; either version 2 of the
// License, or (at your option) any later version. See the LICENSE file for details.

foreach (['I18n', 'Protocol', 'Fields', 'Stats', 'Tokens', 'Drafts', 'Tools', 'Admin'] as $lcmcpFile) {
    require_once __DIR__ . '/src/' . $lcmcpFile . '.php';
}
unset($lcmcpFile);

/** MCP endpoint for AI assistants, protected by access tokens limited to chosen surveys. Reads; writes only drafts and only with consent. */
class LimeControlMcp extends PluginBase
{
    const VERSION = '0.2.0';

    protected static $name = 'LimeControlMcp';
    protected static $description = 'MCP endpoint for AI assistants and agents.';
    protected $storage = 'DbStorage';
    protected $settings = [];

    public function init()
    {
        foreach (['beforeActivate', 'afterSurveyDelete', 'newDirectRequest', 'newUnsecureRequest'] as $event) {
            $this->subscribe($event);
        }
    }

    public function getPluginSettings($getValues = true)
    {
        $settings = parent::getPluginSettings($getValues);
        $settings['tokens'] = ['type' => 'info', 'content' => CHtml::tag('p', [], CHtml::encode(LcmcpI18n::t('settings.info')))
            . CHtml::tag('p', [], CHtml::link(CHtml::encode(LcmcpI18n::t('settings.open')), LcmcpAdmin::url(), ['class' => 'btn btn-primary']))];
        return $settings;
    }

    public function beforeActivate()
    {
        LcmcpTokens::ensure();
    }

    /** A new survey may reuse the number of a deleted one, so tokens must forget it. */
    public function afterSurveyDelete()
    {
        $model = $this->getEvent()->get('model');
        if ($model && !empty($model->sid)) {
            LcmcpTokens::forgetSurvey((int)$model->sid);
        }
    }

    public function newDirectRequest()
    {
        if ($this->getEvent()->get('target') === self::$name) {
            (new LcmcpAdmin())->dispatch((string)$this->getEvent()->get('function'));
        }
    }

    /** MCP endpoint. LimeSurvey exempts plugins/unsecure from its CSRF check; the bearer token replaces the session. */
    public function newUnsecureRequest()
    {
        if ($this->getEvent()->get('target') !== self::$name) {
            return;
        }
        if ($this->getEvent()->get('function') !== 'mcp') {
            throw new CHttpException(404);
        }
        try {
            $reply = $this->answer();
        } catch (Throwable $error) {
            $this->log('MCP request failed: ' . $error->getMessage() . ' in ' . basename($error->getFile()) . ':' . $error->getLine(), CLogger::LEVEL_ERROR);
            $reply = LcmcpProtocol::error(500, null, -32603, 'Internal error');
        }
        $this->send($reply);
    }

    private function answer()
    {
        $headers = LcmcpProtocol::headers($_SERVER);
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        if (!LcmcpProtocol::originAllowed($headers['origin'] ?? null, $host)) {
            return LcmcpProtocol::error(403, null, -32600, 'Origin not allowed');
        }
        if (App()->request->requestType !== 'POST') {
            return LcmcpProtocol::error(405, null, -32600, 'Use POST', ['Allow: POST']);
        }
        $token = LcmcpTokens::authenticate(LcmcpProtocol::credential($headers));
        if ($token === null) {
            return LcmcpProtocol::error(401, null, -32600, 'A valid access token is required', ['WWW-Authenticate: Bearer realm="LimeControlMcp"']);
        }
        if (!LcmcpTokens::allowRequest($token)) {
            return LcmcpProtocol::error(429, null, -32600, 'Too many requests for this token, try again in a minute', ['Retry-After: 60']);
        }
        $body = (string)file_get_contents('php://input', false, null, 0, LcmcpProtocol::MAX_BODY + 1);
        return (new LcmcpProtocol(new LcmcpTools($token), self::VERSION))->handle($body, $headers);
    }

    private function send(array $reply)
    {
        // API clients keep no cookies: without this every call would leave an empty LimeSurvey session behind.
        if (!isset($_COOKIE[App()->session->sessionName])) {
            App()->session->destroy();
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header_remove('Set-Cookie');
        http_response_code($reply['status']);
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        foreach ($reply['headers'] as $header) {
            header($header);
        }
        if ($reply['body'] !== null) {
            header('Content-Type: application/json; charset=UTF-8');
            echo LcmcpProtocol::json($reply['body']);
        }
        App()->end();
    }
}
