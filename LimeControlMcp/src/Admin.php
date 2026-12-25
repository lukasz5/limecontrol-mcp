<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/** Token page served through plugins/direct, for super administrators only. Works without JavaScript. */
final class LcmcpAdmin
{
    const DAYS = [30, 90, 365, 0];

    public static function url()
    {
        return App()->createUrl('plugins/direct', ['plugin' => 'LimeControlMcp', 'function' => 'tokens']);
    }

    public static function endpoint()
    {
        return App()->createAbsoluteUrl('plugins/unsecure', ['plugin' => 'LimeControlMcp', 'function' => 'mcp']);
    }

    public function dispatch($function)
    {
        if ($function !== 'tokens') {
            throw new CHttpException(404);
        }
        $request = App()->request;
        // plugins/direct starts in the site's default language; the panel follows the signed-in user's choice.
        $language = App()->session['adminlang'] ?? '';
        if (is_string($language) && $language !== '') {
            App()->setLanguage($language);
        }
        if (App()->user->isGuest) {
            App()->user->setReturnUrl(self::url());
            App()->getController()->redirect(App()->createUrl('admin/authentication/sa/login'));
        }
        if (!Permission::model()->hasGlobalPermission('superadmin', 'read')) {
            throw new CHttpException(403);
        }
        LcmcpTokens::ensure();
        $view = ['error' => '', 'token' => '', 'form' => ['name' => '', 'level' => LcmcpTokens::STATISTICS, 'surveys' => [], 'minimum' => 5, 'days' => 90, 'drafts' => false]];
        if ($request->requestType === 'POST') {
            $csrf = $request->getPost($request->csrfTokenName);
            if (!is_string($csrf) || !hash_equals((string)$request->csrfToken, $csrf)) {
                throw new CHttpException(403);
            }
            if ($request->getPost('revoke') !== null) {
                LcmcpTokens::revoke((int)$request->getPost('revoke'));
                $request->redirect(self::url());
            }
            $view = $this->create($request) + $view;
        }
        $this->page($view);
    }

    private function create($request)
    {
        $name = $request->getPost('name');
        $surveys = $request->getPost('surveys');
        $form = ['name' => is_string($name) ? trim($name) : '', 'level' => (int)$request->getPost('level'),
            'surveys' => is_array($surveys) ? array_values(array_unique(array_map('intval', $surveys))) : [],
            'minimum' => (int)$request->getPost('minimum'), 'days' => (int)$request->getPost('days'), 'drafts' => $request->getPost('drafts') === '1'];
        $known = array_keys($this->surveys());
        $form['surveys'] = array_values(array_intersect($form['surveys'], $known));
        $error = '';
        if ($form['name'] === '' || mb_strlen($form['name'], 'UTF-8') > 100) {
            $error = 'error.name';
        } elseif (!$form['surveys'] && !$form['drafts']) {
            $error = 'error.surveys';
        } elseif ($form['level'] < LcmcpTokens::STRUCTURE || $form['level'] > LcmcpTokens::TEXTS || $form['minimum'] < 1 || $form['minimum'] > 1000
            || !in_array($form['days'], self::DAYS, true)) {
            $error = 'error.values';
        } elseif ($form['drafts'] && $form['level'] === LcmcpTokens::TEXTS) {
            $error = 'error.drafts';
        }
        if ($error !== '') {
            return ['error' => LcmcpI18n::t($error), 'form' => $form];
        }
        return ['token' => LcmcpTokens::create($form['name'], $form['level'], $form['surveys'], $form['minimum'], $form['days'], App()->user->id, $form['drafts'])];
    }

    /** All surveys with their titles: [sid => title] */
    private function surveys()
    {
        $out = [];
        $rows = App()->db->createCommand()->select('s.sid, s.active, l.surveyls_title')->from('{{surveys}} s')
            ->leftJoin('{{surveys_languagesettings}} l', 'l.surveyls_survey_id=s.sid AND l.surveyls_language=s.language')->order('s.datecreated DESC, s.sid DESC')->queryAll();
        foreach ($rows as $row) {
            $out[(int)$row['sid']] = ['title' => LcmcpFields::plain($row['surveyls_title'], 200), 'active' => $row['active'] === 'Y'];
        }
        return $out;
    }

    private function page(array $view)
    {
        $lang = LcmcpI18n::code(App()->language);
        $surveys = $this->surveys();
        $tokens = LcmcpTokens::all();
        $changes = LcmcpTokens::changes(50);
        $endpoint = self::endpoint();
        $assets = App()->assetManager->publish(dirname(__DIR__) . '/assets');
        $csrf = CHtml::hiddenField(App()->request->csrfTokenName, App()->request->csrfToken, ['id' => false]);
        $back = App()->createUrl('admin/pluginmanager/sa/index');
        $t = static function ($key, array $params = []) {
            return CHtml::encode(LcmcpI18n::t($key, $params));
        };
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
        require dirname(__DIR__) . '/views/tokens.php';
        App()->end();
    }
}
