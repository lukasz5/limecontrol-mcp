<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/** The reading tools, and the way to the writing ones. Every query is limited to the surveys and the level of one token. */
final class LcmcpTools
{
    const MAX_FIELDS = 200;
    const MAX_RESPONSES = 100;

    private $token;

    public function __construct(array $token)
    {
        $this->token = $token;
    }

    public function definitions()
    {
        $survey = ['type' => 'integer', 'description' => 'Survey ID from list_surveys'];
        $language = ['type' => 'string', 'description' => 'Language code of the survey texts, for example "en". Default: base language of the survey'];
        $codes = ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 100,
            'description' => 'Question codes from get_survey, for example ["Q1","Q2"]. Default: all questions'];
        $tools = [
            [LcmcpTokens::STRUCTURE, 'list_surveys', 'List surveys', 'Surveys available to this token: ID, title, languages, whether active, start and expiry date.', [], []],
            [LcmcpTokens::STRUCTURE, 'get_survey', 'Get survey structure', 'Groups and questions of one survey: codes, types, texts, answer options, subquestions and conditions. Contains no answers.',
                ['survey_id' => $survey, 'language' => $language], ['survey_id']],
            [LcmcpTokens::STATISTICS, 'get_response_summary', 'Count responses', 'Number of completed and incomplete responses and the days of the first and last completed one.',
                ['survey_id' => $survey], ['survey_id']],
            [LcmcpTokens::STATISTICS, 'get_question_statistics', 'Get question statistics', 'Totals over completed responses: counts and percentages for choices; mean, median, deviation and range for numbers; '
                . 'only the number of answers for texts and dates. Questions with too few answers are suppressed. Percentages use "answered" as the base.',
                ['survey_id' => $survey, 'question_codes' => $codes, 'language' => $language], ['survey_id']],
            [LcmcpTokens::RESPONSES, 'list_responses', 'List single responses', 'Completed responses, one by one and in order of ID. Continue with after_id = next_after_id until it is null. '
                . 'Never contains participant codes, IP addresses, uploaded files or encrypted questions.',
                ['survey_id' => $survey, 'question_codes' => $codes, 'after_id' => ['type' => 'integer', 'minimum' => 0, 'description' => 'Return responses with a higher ID. Default: 0'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_RESPONSES, 'description' => 'Default: 25'], 'language' => $language], ['survey_id']],
        ];
        $out = [];
        foreach ($tools as [$level, $name, $title, $description, $properties, $required]) {
            if ($this->token['level'] >= $level) {
                $schema = ['type' => 'object', 'properties' => $properties ?: new stdClass(), 'additionalProperties' => false];
                $out[] = ['name' => $name, 'title' => $title, 'description' => $description, 'inputSchema' => $schema + ($required ? ['required' => $required] : []),
                    'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]];
            }
        }
        foreach ($this->token['drafts'] ? LcmcpDrafts::definitions() : [] as [$name, $title, $description, $properties, $required, $overwrites]) {
            $out[] = ['name' => $name, 'title' => $title, 'description' => $description,
                'inputSchema' => ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false, 'required' => $required],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => $overwrites, 'idempotentHint' => $overwrites, 'openWorldHint' => false]];
        }
        return $out;
    }

    public function call($name, array $arguments)
    {
        foreach ($this->definitions() as $tool) {
            if ($tool['name'] === $name) {
                $unknown = array_diff(array_keys($arguments), array_keys((array)$tool['inputSchema']['properties']));
                if ($unknown) {
                    throw new LcmcpToolError('Unknown argument: ' . LcmcpFields::cut(implode(', ', $unknown), 200));
                }
                if (LcmcpDrafts::has($name)) {
                    return (new LcmcpDrafts($this->token))->call($name, $arguments);
                }
                return $this->{lcfirst(str_replace('_', '', ucwords($name, '_')))}($arguments);
            }
        }
        throw new LcmcpToolError('This token does not allow the tool');
    }

    private function listSurveys()
    {
        $out = [];
        foreach ($this->token['surveys'] as $sid) {
            $survey = Survey::model()->findByPk($sid);
            if ($survey) {
                $out[] = $this->head($survey, $survey->language);
            }
        }
        return ['surveys' => $out];
    }

    private function getSurvey(array $arguments)
    {
        $survey = $this->survey($arguments);
        $language = $this->language($survey, $arguments);
        $sid = (int)$survey->sid;
        $db = App()->db;
        $questions = $db->createCommand()->select('q.qid, q.parent_qid, q.gid, q.type, q.title, q.other, q.mandatory, q.encrypted, q.relevance, q.scale_id, l.question, l.help')
            ->from('{{questions}} q')->leftJoin('{{question_l10ns}} l', 'l.qid=q.qid AND l.language=:l', [':l' => $language])
            ->where('q.sid=:s', [':s' => $sid])->order('q.question_order, q.qid')->queryAll();
        $children = [];
        foreach ($questions as $row) {
            if ((int)$row['parent_qid']) {
                $children[$row['parent_qid']][] = $row;
            }
        }
        $answers = $this->answers($sid, $language);
        $byGroup = [];
        foreach ($questions as $row) {
            if ((int)$row['parent_qid']) {
                continue;
            }
            $item = ['code' => $row['title'], 'type' => LcmcpFields::TYPES[$row['type']] ?? 'unknown', 'text' => LcmcpFields::plain($row['question']),
                'mandatory' => in_array($row['mandatory'], ['Y', 'S'], true)];
            $optional = ['help' => LcmcpFields::plain($row['help']), 'condition' => in_array(trim((string)$row['relevance']), ['', '1'], true) ? '' : LcmcpFields::cut((string)$row['relevance'], 1000)];
            foreach ($optional as $key => $text) {
                if ($text !== '') {
                    $item[$key] = $text;
                }
            }
            if ($row['encrypted'] === 'Y') {
                $item['encrypted'] = true;
            }
            if ($row['other'] === 'Y') {
                $item['has_other_option'] = true;
            }
            foreach ($children[$row['qid']] ?? [] as $child) {
                $item[(int)$child['scale_id'] ? 'columns' : 'subquestions'][] = ['code' => $child['title'], 'text' => LcmcpFields::plain($child['question'], 500)];
            }
            foreach ($answers[$row['qid']] ?? [] as $scale => $options) {
                foreach ($options as $code => $label) {
                    $item[$scale ? 'answer_options_2' : 'answer_options'][] = ['code' => (string)$code, 'text' => $label];
                }
            }
            $byGroup[$row['gid']][] = $item;
        }
        $groups = $db->createCommand()->select('g.gid, l.group_name, l.description')->from('{{groups}} g')
            ->leftJoin('{{group_l10ns}} l', 'l.gid=g.gid AND l.language=:l', [':l' => $language])
            ->where('g.sid=:s', [':s' => $sid])->order('g.group_order, g.gid')->queryAll();
        $out = $this->head($survey, $language) + ['language' => $language, 'groups' => []];
        foreach ($groups as $group) {
            $out['groups'][] = ['group_id' => (int)$group['gid'], 'name' => LcmcpFields::plain($group['group_name'], 500), 'description' => LcmcpFields::plain($group['description']),
                'questions' => $byGroup[$group['gid']] ?? []];
        }
        return $out;
    }

    private function getResponseSummary(array $arguments)
    {
        $survey = $this->survey($arguments);
        $table = $this->table($survey);
        $count = static function ($where) use ($table) {
            return (int)App()->db->createCommand()->select('COUNT(*)')->from($table)->where($where)->queryScalar();
        };
        $out = ['survey_id' => (int)$survey->sid, 'completed' => $count('submitdate IS NOT NULL'), 'incomplete' => $count('submitdate IS NULL')];
        if ($survey->datestamp === 'Y') {
            $days = App()->db->createCommand()->select('MIN(submitdate) AS first, MAX(submitdate) AS last')->from($table)->queryRow();
            $out += ['first_completed' => self::day($days['first']), 'last_completed' => self::day($days['last'])];
        }
        return $out;
    }

    private function getQuestionStatistics(array $arguments)
    {
        $survey = $this->survey($arguments);
        $language = $this->language($survey, $arguments);
        $table = $this->table($survey);
        $db = App()->db;
        $out = [];
        $fields = $this->fields($survey, $language, $arguments);
        foreach (array_slice($fields, 0, self::MAX_FIELDS) as $field) {
            $item = ['key' => $field['key'], 'text' => $field['text'], 'kind' => $field['kind']];
            if (in_array($field['kind'], ['encrypted', 'file'], true)) {
                $out[] = $item + ['withheld' => true];
                continue;
            }
            $column = $db->quoteColumnName($field['column']);
            if ($field['rank'] && in_array($db->driverName, ['pgsql', 'mysql', 'mysqli'], true)) {
                // PostgreSQL cannot group by a json column.
                $column = 'CAST(' . $column . ' AS ' . ($db->driverName === 'pgsql' ? 'text' : 'CHAR') . ')';
            }
            // Texts and dates are only counted; their values never leave the database here.
            $value = in_array($field['kind'], ['choice', 'number'], true) ? $column
                : 'CASE WHEN ' . $column . ' IS NULL THEN NULL ELSE ' . ($field['kind'] === 'date' ? "'x'" : 'CASE WHEN ' . $column . " LIKE '_%' THEN 'x' ELSE '' END") . ' END';
            $rows = $db->createCommand('SELECT ' . $value . ' AS v, COUNT(*) AS c FROM ' . $db->quoteTableName($table)
                . ' WHERE submitdate IS NOT NULL GROUP BY ' . $value)->queryAll();
            $counts = array_map(static function ($row) use ($field) {
                return [$field['rank'] ? LcmcpFields::ranked($row['v'], $field['rank']) : $row['v'], $row['c']];
            }, $rows);
            $out[] = $item + LcmcpStats::summary($field['kind'], $counts, $field['options'], $this->token['minimum'], in_array($field['type'], ['M', 'P'], true));
        }
        return ['survey_id' => (int)$survey->sid, 'language' => $language, 'minimum_answers' => $this->token['minimum'], 'statistics' => $out]
            + (count($fields) > self::MAX_FIELDS ? ['truncated' => 'Only the first ' . self::MAX_FIELDS . ' columns are included. Use question_codes.'] : []);
    }

    private function listResponses(array $arguments)
    {
        $survey = $this->survey($arguments);
        $language = $this->language($survey, $arguments);
        $table = $this->table($survey);
        $after = self::integer($arguments, 'after_id', 0, 0, PHP_INT_MAX);
        $limit = self::integer($arguments, 'limit', 25, 1, self::MAX_RESPONSES);
        $shown = [];
        $omitted = [];
        foreach ($this->fields($survey, $language, $arguments) as $field) {
            if (in_array($field['kind'], ['encrypted', 'file'], true) || ($field['kind'] === 'text' && $this->token['level'] < LcmcpTokens::TEXTS)) {
                $omitted[] = ['key' => $field['key'], 'reason' => $field['kind'] === 'text' ? 'free text is not allowed for this token' : $field['kind']];
            } elseif (count($shown) < self::MAX_FIELDS) {
                $shown[] = $field;
            } else {
                $omitted[] = ['key' => $field['key'], 'reason' => 'too many columns, use question_codes'];
            }
        }
        $rows = App()->db->createCommand()->select(array_values(array_unique(array_merge(['id', 'submitdate'], array_column($shown, 'column')))))->from($table)
            ->where('submitdate IS NOT NULL AND id > :a', [':a' => $after])->order('id')->limit($limit + 1)->queryAll();
        $more = count($rows) > $limit;
        $responses = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $answers = [];
            foreach ($shown as $field) {
                $value = $field['rank'] ? LcmcpFields::ranked($row[$field['column']], $field['rank']) : $row[$field['column']];
                if ($value === null || $value === '') {
                    continue;
                }
                if ($field['kind'] === 'choice' && !array_key_exists((string)$value, $field['options'])) {
                    $value = '(unknown code)';
                } elseif ($field['kind'] === 'number') {
                    // An array of numbers is stored as text, so a respondent could have typed anything.
                    $value = is_numeric($value) ? (float)$value : '(not a number)';
                }
                $answers[$field['key']] = is_string($value) ? LcmcpFields::cut($value, 2000) : $value;
            }
            $responses[] = ['id' => (int)$row['id']] + ($survey->datestamp === 'Y' ? ['completed_on' => self::day($row['submitdate'])] : [])
                + ['answers' => $answers ?: new stdClass()];
        }
        $columns = array_map(static function ($field) {
            return ['key' => $field['key'], 'text' => $field['text'], 'kind' => $field['kind']] + ($field['kind'] === 'choice' ? ['options' => (object)$field['options']] : []);
        }, $shown);
        return ['survey_id' => (int)$survey->sid, 'language' => $language, 'columns' => $columns, 'omitted_columns' => $omitted, 'responses' => $responses,
            'next_after_id' => $more ? end($responses)['id'] : null];
    }

    private function survey(array $arguments)
    {
        return self::allowedSurvey($this->token, $arguments);
    }

    public static function allowedSurvey(array $token, array $arguments)
    {
        $sid = self::integer($arguments, 'survey_id', null, 1, PHP_INT_MAX);
        $survey = in_array($sid, $token['surveys'], true) ? Survey::model()->findByPk($sid) : null;
        if (!$survey) {
            // The same answer for missing and forbidden surveys.
            throw new LcmcpToolError('Survey ' . $sid . ' is not available to this token. Use list_surveys.');
        }
        return $survey;
    }

    private function language($survey, array $arguments)
    {
        return self::surveyLanguage($survey, $arguments);
    }

    public static function surveyLanguage($survey, array $arguments)
    {
        $language = $arguments['language'] ?? $survey->language;
        if (!in_array($language, $survey->allLanguages, true)) {
            throw new LcmcpToolError('This survey has the languages: ' . implode(', ', $survey->allLanguages));
        }
        return $language;
    }

    public static function integer(array $arguments, $name, $default, $min, $max)
    {
        $value = $arguments[$name] ?? $default;
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (int)$value;
        }
        if (!is_int($value) || $value < $min || $value > $max) {
            throw new LcmcpToolError($name . ' must be an integer' . ($max === PHP_INT_MAX ? ' of at least ' . $min : ' from ' . $min . ' to ' . $max));
        }
        return $value;
    }

    private function table($survey)
    {
        if ($survey->active !== 'Y' || !$survey->hasResponsesTable) {
            throw new LcmcpToolError('Survey ' . (int)$survey->sid . ' is not active, so it has no responses to read.');
        }
        return Response::model((int)$survey->sid)->tableName();
    }

    private function head($survey, $language)
    {
        $texts = App()->db->createCommand()->select('surveyls_title, surveyls_description')->from('{{surveys_languagesettings}}')
            ->where('surveyls_survey_id=:s AND surveyls_language=:l', [':s' => (int)$survey->sid, ':l' => $language])->queryRow() ?: [];
        return ['survey_id' => (int)$survey->sid, 'title' => LcmcpFields::plain($texts['surveyls_title'] ?? '', 500),
            'description' => LcmcpFields::plain($texts['surveyls_description'] ?? ''), 'active' => $survey->active === 'Y',
            'anonymous' => $survey->anonymized === 'Y', 'languages' => array_values($survey->allLanguages),
            'starts' => $survey->startdate ?: null, 'expires' => $survey->expires ?: null];
    }

    private static function day($date)
    {
        return $date ? substr((string)$date, 0, 10) : null;
    }

    /** Answer options: [qid => [scale => [code => label]]] */
    private function answers($sid, $language)
    {
        $out = [];
        $rows = App()->db->createCommand()->select('a.qid, a.code, a.scale_id, l.answer')->from('{{answers}} a')
            ->join('{{questions}} q', 'q.qid=a.qid')->leftJoin('{{answer_l10ns}} l', 'l.aid=a.aid AND l.language=:l', [':l' => $language])
            ->where('q.sid=:s', [':s' => (int)$sid])->order('a.qid, a.scale_id, a.sortorder, a.code')->queryAll();
        foreach ($rows as $row) {
            $out[$row['qid']][(int)$row['scale_id']][$row['code']] = LcmcpFields::plain($row['answer'], 500);
        }
        return $out;
    }

    /** Columns of the response table that belong to questions, with what each may reveal. */
    private function fields($survey, $language, array $arguments)
    {
        $wanted = $arguments['question_codes'] ?? null;
        if ($wanted !== null && (!is_array($wanted) || !$wanted || count($wanted) > 100 || array_filter($wanted, 'is_string') !== $wanted)) {
            throw new LcmcpToolError('question_codes must be a list of 1 to 100 question codes');
        }
        $sid = (int)$survey->sid;
        Yii::import('application.helpers.common_helper', true);
        $columns = App()->db->schema->getTable($this->table($survey), true)->columnNames;
        $answers = $this->answers($sid, $language);
        $children = [];
        foreach (App()->db->createCommand()->select('q.parent_qid, q.title, l.question')->from('{{questions}} q')
            ->leftJoin('{{question_l10ns}} l', 'l.qid=q.qid AND l.language=:l', [':l' => $language])
            ->where('q.sid=:s AND q.parent_qid<>0 AND q.scale_id=0', [':s' => $sid])->order('q.question_order')->queryAll() as $row) {
            $children[$row['parent_qid']][$row['title']] = LcmcpFields::plain($row['question'], 500);
        }
        $out = [];
        $known = [];
        foreach (createFieldMap($survey, 'full', true, false, $language) as $column => $field) {
            if (empty($field['qid']) || !isset($field['title'])) {
                continue;
            }
            $known[$field['title']] = true;
            $kind = LcmcpFields::kind($field);
            $rank = 0;
            if ($field['type'] === 'R' && $kind !== 'none' && !in_array((string)$column, $columns, true)) {
                // LimeSurvey 7 keeps the whole ranking as a JSON list in the column of the question.
                $rank = (int)$field['aid'];
                $column = 'Q' . (int)$field['qid'];
            }
            if ($kind === 'none' || ($wanted !== null && !in_array($field['title'], $wanted, true)) || !in_array((string)$column, $columns, true)) {
                continue;
            }
            $parts = array_filter([$field['question'] ?? '', $field['subquestion'] ?? '', $field['subquestion1'] ?? '', $field['subquestion2'] ?? '', $field['scale'] ?? ''], 'strlen');
            $out[] = ['column' => (string)$column, 'key' => LcmcpFields::key($field), 'kind' => $kind, 'type' => (string)$field['type'], 'rank' => $rank,
                'text' => implode(' | ', array_map(static function ($part) {
                    return LcmcpFields::plain($part, 500);
                }, $parts)),
                'options' => $kind === 'choice' ? LcmcpFields::options($field, $answers[$field['qid']] ?? [], $children[$field['qid']] ?? [], $survey->allLanguages) : []];
        }
        if ($wanted !== null && ($missing = array_diff($wanted, array_map('strval', array_keys($known))))) {
            throw new LcmcpToolError('Unknown question codes: ' . LcmcpFields::cut(implode(', ', $missing), 300) . '. Use get_survey.');
        }
        return $out;
    }
}
