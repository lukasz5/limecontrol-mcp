<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Copyright (C) 2026 LimeControl contributors

/**
 * Tools that write: they create inactive surveys and edit inactive surveys of the token. Nothing here activates,
 * sends or deletes. Texts are stored as plain text, so a model cannot add markup, scripts or expressions.
 */
final class LcmcpDrafts
{
    const MAX_QUESTIONS = 300;
    const MAX_ITEMS = 100;
    const SURVEYS_PER_DAY = 20;

    /** type name => [LimeSurvey code, needs answer options, needs subquestions, may have "other"] */
    const TYPES = [
        'list_radio' => ['L', true, false, true], 'list_dropdown' => ['!', true, false, true], 'list_with_comment' => ['O', true, false, false],
        'multiple_choice' => ['M', false, true, true], 'yes_no' => ['Y', false, false, false], 'five_point_choice' => ['5', false, false, false],
        'short_text' => ['S', false, false, false], 'long_text' => ['T', false, false, false], 'multiple_short_text' => ['Q', false, true, false],
        'numerical' => ['N', false, false, false], 'multiple_numerical' => ['K', false, true, false], 'date' => ['D', false, false, false],
        'ranking' => ['R', true, false, false], 'array' => ['F', true, true, false], 'array_five_point' => ['A', false, true, false],
        'array_ten_point' => ['B', false, true, false], 'array_yes_no_uncertain' => ['C', false, true, false], 'text_display' => ['X', false, false, false],
    ];

    const SURVEY_TEXTS = ['title' => 'surveyls_title', 'description' => 'surveyls_description', 'welcome_text' => 'surveyls_welcometext', 'end_text' => 'surveyls_endtext'];

    private $token;

    public function __construct(array $token)
    {
        $this->token = $token;
    }

    /** [name, title, description, properties, required, overwrites existing texts] */
    public static function definitions()
    {
        $sid = ['type' => 'integer', 'description' => 'Survey ID from list_surveys. The survey must be inactive'];
        $language = ['type' => 'string', 'description' => 'Language of the texts to change. Default: base language of the survey'];
        $text = static function ($description) {
            return ['type' => 'string', 'description' => $description . '. Plain text; no HTML and no curly brackets'];
        };
        $items = static function ($description) {
            return ['type' => 'array', 'maxItems' => self::MAX_ITEMS, 'description' => $description, 'items' => ['type' => 'object', 'additionalProperties' => false,
                'properties' => ['code' => ['type' => 'string'], 'text' => ['type' => 'string']], 'required' => ['code', 'text']]];
        };
        $showIf = ['type' => 'object', 'additionalProperties' => false, 'required' => ['question_code'],
            'description' => 'Show the question only after certain answers to an earlier choice question',
            'properties' => ['question_code' => ['type' => 'string', 'description' => 'Code of an earlier question of a list, yes_no, five_point_choice or multiple_choice type'],
                'subquestion_code' => ['type' => 'string', 'description' => 'Only for multiple_choice: show the question when this item is selected'],
                'equals' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => self::MAX_ITEMS,
                    'description' => 'Answer codes, any of which shows the question; "Y" or "N" for yes_no, "-oth-" for the other option. Not for multiple_choice']]];
        $surveyTexts = ['title' => $text('Title, up to 200 characters'), 'description' => $text('Short description'),
            'welcome_text' => $text('Text of the welcome page'), 'end_text' => $text('Text shown after the survey is sent')];
        $review = ' The survey stays an inactive draft: a person reviews and activates it in LimeSurvey.';
        return [
            ['create_survey', 'Create a draft survey', 'Creates an empty inactive survey in one language. Then add groups and questions.' . $review,
                $surveyTexts + ['language' => ['type' => 'string', 'description' => 'Language code, for example "en", "pl" or "de"']], ['title', 'language'], false],
            ['update_survey', 'Change survey texts', 'Replaces the given texts of an inactive survey. Texts that are not given stay as they are.',
                ['survey_id' => $sid] + $surveyTexts + ['language' => $language], ['survey_id'], true],
            ['add_group', 'Add a question group', 'Adds a group (by default one page) at the end of an inactive survey.',
                ['survey_id' => $sid, 'name' => $text('Name of the group'), 'description' => $text('Text above the questions')], ['survey_id', 'name'], false],
            ['update_group', 'Change a question group', 'Replaces the name or description of a group in an inactive survey.',
                ['survey_id' => $sid, 'group_id' => ['type' => 'integer', 'description' => 'group_id from get_survey'], 'name' => $text('Name of the group'),
                    'description' => $text('Text above the questions'), 'language' => $language], ['survey_id', 'group_id'], true],
            ['add_question', 'Add a question', 'Adds a question at the end of a group in an inactive survey. list_*, ranking and array need answer_options; '
                . 'multiple_*, and array* need subquestions. The type and code cannot be changed later with these tools.',
                ['survey_id' => $sid, 'group_id' => ['type' => 'integer', 'description' => 'group_id from add_group or get_survey'],
                    'code' => ['type' => 'string', 'description' => 'Unique question code: a letter, then letters and digits, up to 20 characters'],
                    'type' => ['type' => 'string', 'enum' => array_keys(self::TYPES)], 'text' => $text('The question'), 'help' => $text('Hint for the respondent'),
                    'mandatory' => ['type' => 'boolean', 'description' => 'Default: false'],
                    'has_other_option' => ['type' => 'boolean', 'description' => 'Adds "Other" with a text field. Only for list_radio, list_dropdown and multiple_choice'],
                    'answer_options' => $items('Answer options in order. Codes: letters and digits, up to 5 characters'),
                    'subquestions' => $items('Items or rows in order. Codes: letters and digits, up to 20 characters'), 'show_if' => $showIf],
                ['survey_id', 'group_id', 'code', 'type', 'text'], false],
            ['update_question', 'Change a question', 'Replaces the given parts of a question in an inactive survey. Options and subquestions with a known code get the new text, '
                . 'those with a new code are added at the end; none are removed.',
                ['survey_id' => $sid, 'code' => ['type' => 'string', 'description' => 'Question code from get_survey'], 'text' => $text('The question'),
                    'help' => $text('Hint for the respondent'), 'mandatory' => ['type' => 'boolean'], 'answer_options' => $items('Options to change or add'),
                    'subquestions' => $items('Subquestions to change or add'), 'show_if' => $showIf, 'language' => $language], ['survey_id', 'code'], true],
        ];
    }

    public static function has($name)
    {
        return in_array($name, array_column(self::definitions(), 0), true);
    }

    /** All or nothing: an error in any step leaves the survey as it was. */
    public function call($name, array $arguments)
    {
        $transaction = App()->db->beginTransaction();
        try {
            $result = $this->{lcfirst(str_replace('_', '', ucwords($name, '_')))}($arguments);
            $transaction->commit();
            return $result;
        } catch (Throwable $error) {
            $transaction->rollback();
            throw $error;
        }
    }

    // ---- Rules without LimeSurvey ----

    /** Checked plain text, ready to be stored in a field that LimeSurvey prints as HTML. */
    public static function text($value, $name, $limit, $required = false)
    {
        if (!is_string($value) || ($required && trim($value) === '')) {
            throw new LcmcpToolError($name . ' must be a' . ($required ? ' non-empty' : '') . ' text');
        }
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if (!mb_check_encoding($value, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new LcmcpToolError($name . ' contains characters that cannot be stored');
        }
        if (mb_strlen($value, 'UTF-8') > $limit) {
            throw new LcmcpToolError($name . ' can have up to ' . $limit . ' characters');
        }
        if (strpbrk($value, '{}') !== false) {
            throw new LcmcpToolError($name . ' must not contain curly brackets. Placeholders and expressions can only be added by a person in LimeSurvey');
        }
        return str_replace("\n", '<br />', htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8'));
    }

    /** Titles and names are printed both as HTML and as plain text, so they stay unescaped and may not look like markup. */
    public static function title($value, $name)
    {
        self::text($value, $name, 200, true);
        if (preg_match('/[<>\n\r]/', trim($value)) || html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8') !== $value) {
            throw new LcmcpToolError($name . ' must be one line without < and > or HTML entities');
        }
        return trim($value);
    }

    /** True when a stored text holds nothing that a plain replacement would destroy. */
    public static function replaceable($stored)
    {
        return strpbrk((string)$stored, '{}') === false && strip_tags((string)$stored, '<br><p>') === (string)$stored && !preg_match('~<p\s~i', (string)$stored);
    }

    /** Checked options or subquestions: [code => stored text] */
    public static function items($value, $name, $length)
    {
        if (!is_array($value) || !$value || count($value) > self::MAX_ITEMS || array_keys($value) !== range(0, count($value) - 1)) {
            throw new LcmcpToolError($name . ' must be a list of 1 to ' . self::MAX_ITEMS . ' items');
        }
        $out = [];
        $seen = [];
        foreach ($value as $item) {
            $code = is_array($item) ? ($item['code'] ?? null) : null;
            if (!is_string($code) || !preg_match('/^[A-Za-z0-9]{1,' . $length . '}$/D', $code) || array_diff(array_keys($item), ['code', 'text'])) {
                throw new LcmcpToolError($name . ': each item needs a code of 1 to ' . $length . ' letters and digits and a text');
            }
            if ($name === 'subquestions' && preg_match('/^(other|time|.*comment)$/i', $code)) {
                throw new LcmcpToolError('subquestions: the code ' . $code . ' is reserved');
            }
            if (isset($seen[strtolower($code)])) {
                throw new LcmcpToolError($name . ': the code ' . $code . ' is used twice');
            }
            $seen[strtolower($code)] = true;
            $out[] = [$code, self::text($item['text'] ?? null, $name . ' ' . $code, 2000, true)];
        }
        return $out;
    }

    /** Conditions these tools write; only such conditions may be replaced by them. */
    public static function relevance($variable, array $values)
    {
        return implode(' or ', array_map(static function ($value) use ($variable) {
            return $variable . '.NAOK == "' . $value . '"';
        }, $values));
    }

    public static function ownRelevance($stored)
    {
        $one = '[A-Za-z0-9_]+\.NAOK == "[A-Za-z0-9-]+"';
        return in_array(trim((string)$stored), ['', '1'], true) || preg_match('/^' . $one . '( or ' . $one . ')*$/D', trim((string)$stored));
    }

    // ---- Tools ----

    private function createSurvey(array $arguments)
    {
        $texts = $this->surveyTexts($arguments);
        $language = $arguments['language'] ?? null;
        App()->loadHelper('surveytranslator');
        if (!is_string($language) || !array_key_exists($language, getLanguageDataRestricted())) {
            throw new LcmcpToolError('Unknown language code, or a language that is switched off on this server');
        }
        $recent = App()->db->createCommand()->select('COUNT(*)')->from(LcmcpTokens::LOG)
            ->where('token_id=:t AND action=:a AND at>:s', [':t' => $this->token['id'], ':a' => 'create_survey', ':s' => time() - 86400])->queryScalar();
        if ($recent >= self::SURVEYS_PER_DAY) {
            throw new LcmcpToolError('This token has created ' . self::SURVEYS_PER_DAY . ' surveys in 24 hours, which is the limit');
        }
        $owner = User::model()->findByPk($this->token['created_by']);
        if (!$owner) {
            throw new LcmcpToolError('The user who created this token no longer exists, so a new survey would have no owner. Ask for a new token');
        }
        do {
            $sid = random_int(100000, 999999);
        } while (App()->db->createCommand()->select('sid')->from('{{surveys}}')->where('sid=:s', [':s' => $sid])->queryScalar());
        $survey = new Survey();
        foreach (['sid' => $sid, 'gsid' => 1, 'owner_id' => (int)$owner->uid, 'admin' => $owner->full_name, 'adminemail' => $owner->email, 'active' => 'N',
            'language' => $language, 'additional_languages' => '', 'format' => 'G', 'datecreated' => date('Y-m-d H:i:s')] as $name => $value) {
            $survey->$name = $value;
        }
        // The rules of LimeSurvey ask what the signed-in user may choose. A token has no such user and must not get one; every value above is our own.
        if (!$survey->save(false)) {
            throw new RuntimeException('Survey could not be saved');
        }
        $settings = new SurveyLanguageSetting();
        $settings->surveyls_survey_id = $sid;
        $settings->surveyls_language = $language;
        $this->store($settings, $texts);
        Permission::model()->giveAllSurveyPermissions((int)$owner->uid, $sid);
        if (!LcmcpTokens::addSurvey($this->token['id'], $sid)) {
            throw new RuntimeException('The new survey could not be added to the token');
        }
        $this->log($sid, 'create_survey', $texts['surveyls_title']);
        return ['survey_id' => $sid, 'active' => false, 'language' => $language, 'next' => 'Use add_group, then add_question. A person activates the survey in LimeSurvey.'];
    }

    private function updateSurvey(array $arguments)
    {
        $survey = $this->survey($arguments);
        $language = $this->language($survey, $arguments);
        $texts = $this->surveyTexts($arguments);
        $row = SurveyLanguageSetting::model()->findByAttributes(['surveyls_survey_id' => $survey->sid, 'surveyls_language' => $language]);
        if (!$row) {
            throw new LcmcpToolError('This survey has no texts in the language ' . $language . ' yet. Add them in LimeSurvey first');
        }
        $this->replace($row, $texts);
        $this->log($survey->sid, 'update_survey', $this->named($arguments, array_keys(self::SURVEY_TEXTS), $language));
        return ['survey_id' => (int)$survey->sid, 'updated' => true];
    }

    private function addGroup(array $arguments)
    {
        $survey = $this->survey($arguments);
        $texts = $this->groupTexts($arguments);
        if (!isset($texts['group_name'])) {
            throw new LcmcpToolError('name must be a non-empty text');
        }
        $last = App()->db->createCommand()->select('COUNT(*) AS c, MAX(group_order) AS o')->from('{{groups}}')->where('sid=:s', [':s' => $survey->sid])->queryRow();
        if ($last['c'] >= self::MAX_ITEMS) {
            throw new LcmcpToolError('A survey can have up to ' . self::MAX_ITEMS . ' groups here');
        }
        $group = new QuestionGroup();
        $group->sid = (int)$survey->sid;
        $this->store($group, ['group_order' => $last['c'] ? (int)$last['o'] + 1 : 0, 'grelevance' => '1']);
        foreach ($survey->allLanguages as $language) {
            $row = new QuestionGroupL10n();
            $row->gid = $group->gid;
            $row->language = $language;
            $this->store($row, $texts + ['description' => '']);
        }
        $this->log($survey->sid, 'add_group', $texts['group_name']);
        return ['survey_id' => (int)$survey->sid, 'group_id' => (int)$group->gid];
    }

    private function updateGroup(array $arguments)
    {
        $survey = $this->survey($arguments);
        $language = $this->language($survey, $arguments);
        $group = $this->group($survey, $arguments);
        $row = QuestionGroupL10n::model()->findByAttributes(['gid' => $group->gid, 'language' => $language]);
        if (!$row) {
            throw new LcmcpToolError('This group has no texts in the language ' . $language . ' yet. Add them in LimeSurvey first');
        }
        $this->replace($row, $this->groupTexts($arguments));
        $this->log($survey->sid, 'update_group', $group->gid . ': ' . $this->named($arguments, ['name', 'description'], $language));
        return ['survey_id' => (int)$survey->sid, 'group_id' => (int)$group->gid, 'updated' => true];
    }

    private function addQuestion(array $arguments)
    {
        $survey = $this->survey($arguments);
        $group = $this->group($survey, $arguments);
        $code = $arguments['code'] ?? null;
        if (!is_string($code) || !preg_match('/^[A-Za-z][A-Za-z0-9]{0,19}$/D', $code)) {
            throw new LcmcpToolError('code must start with a letter and have up to 20 letters and digits');
        }
        $name = $arguments['type'] ?? null;
        if (!is_string($name) || !isset(self::TYPES[$name])) {
            throw new LcmcpToolError('type must be one of: ' . implode(', ', array_keys(self::TYPES)));
        }
        [$type, $needsAnswers, $needsSubquestions, $mayOther] = self::TYPES[$name];
        $texts = $this->questionTexts($arguments);
        if (!isset($texts['question'])) {
            throw new LcmcpToolError('text must be a non-empty text');
        }
        $lists = $this->lists($arguments);
        foreach (['answer_options' => $needsAnswers, 'subquestions' => $needsSubquestions] as $list => $needed) {
            if ($needed !== isset($lists[$list])) {
                throw new LcmcpToolError('The type ' . $name . ($needed ? ' needs ' : ' does not use ') . $list);
            }
        }
        $other = $this->flag($arguments, 'has_other_option');
        if ($other && !$mayOther) {
            throw new LcmcpToolError('The type ' . $name . ' cannot have an "other" option');
        }
        $db = App()->db;
        if ($db->createCommand()->select('COUNT(*)')->from('{{questions}}')->where('sid=:s AND parent_qid=0', [':s' => $survey->sid])->queryScalar() >= self::MAX_QUESTIONS) {
            throw new LcmcpToolError('A survey can have up to ' . self::MAX_QUESTIONS . ' questions here');
        }
        $last = $db->createCommand()->select('COUNT(*) AS c, MAX(question_order) AS o')->from('{{questions}}')
            ->where('gid=:g AND parent_qid=0', [':g' => $group->gid])->queryRow();
        $order = $last['c'] ? (int)$last['o'] + 1 : 0;
        $question = new Question();
        $question->sid = (int)$survey->sid;
        $question->gid = (int)$group->gid;
        $question->parent_qid = 0;
        $question->type = $type;
        $this->store($question, ['title' => $code, 'question_theme_name' => '', 'other' => $other ? 'Y' : 'N', 'mandatory' => $this->flag($arguments, 'mandatory') ? 'Y' : 'N', 'encrypted' => 'N',
            'question_order' => $order, 'scale_id' => 0, 'relevance' => isset($arguments['show_if']) ? $this->condition($survey, $arguments['show_if'], (int)$group->group_order, $order) : '1']);
        foreach ($survey->allLanguages as $language) {
            $row = new QuestionL10n();
            $row->qid = $question->qid;
            $row->language = $language;
            $this->store($row, $texts + ['help' => '', 'script' => '']);
        }
        $this->mergeLists($survey, $question, $lists, $survey->language);
        $this->log($survey->sid, 'add_question', $code);
        return ['survey_id' => (int)$survey->sid, 'group_id' => (int)$group->gid, 'code' => $code];
    }

    private function updateQuestion(array $arguments)
    {
        $survey = $this->survey($arguments);
        $language = $this->language($survey, $arguments);
        $code = $arguments['code'] ?? null;
        $question = is_string($code) ? Question::model()->findByAttributes(['sid' => $survey->sid, 'title' => $code, 'parent_qid' => 0]) : null;
        if (!$question || $question->title !== $code) {
            throw new LcmcpToolError('Unknown question code. Use get_survey');
        }
        $texts = $this->questionTexts($arguments);
        $lists = $this->lists($arguments);
        $changes = [];
        if (isset($arguments['mandatory'])) {
            $changes['mandatory'] = $this->flag($arguments, 'mandatory') ? 'Y' : 'N';
        }
        if (isset($arguments['show_if'])) {
            if (!self::ownRelevance($question->relevance)) {
                throw new LcmcpToolError('The condition of this question was written in LimeSurvey. Change it there');
            }
            $group = QuestionGroup::model()->findByPk($question->gid);
            $changes['relevance'] = $this->condition($survey, $arguments['show_if'], (int)$group->group_order, (int)$question->question_order);
        }
        if (!$texts && !$lists && !$changes) {
            throw new LcmcpToolError('Nothing to change was given');
        }
        $known = array_flip(array_map(static function ($type) {
            return $type[0];
        }, self::TYPES));
        [, $needsAnswers, $needsSubquestions] = self::TYPES[$known[$question->type] ?? ''] ?? [null, false, false];
        if ((isset($lists['answer_options']) && !$needsAnswers) || (isset($lists['subquestions']) && !$needsSubquestions)) {
            throw new LcmcpToolError('Options or subquestions of this question type can only be changed in LimeSurvey');
        }
        if ($changes) {
            $this->store($question, $changes);
        }
        if ($texts) {
            $row = QuestionL10n::model()->findByAttributes(['qid' => $question->qid, 'language' => $language]);
            if (!$row) {
                throw new LcmcpToolError('This question has no texts in the language ' . $language . ' yet. Add them in LimeSurvey first');
            }
            $this->replace($row, $texts);
        }
        $this->mergeLists($survey, $question, $lists, $language);
        $this->log($survey->sid, 'update_question', $code . ': ' . $this->named($arguments, ['text', 'help', 'mandatory', 'answer_options', 'subquestions', 'show_if'], $language));
        return ['survey_id' => (int)$survey->sid, 'code' => $code, 'updated' => true];
    }

    // ---- Helpers ----

    private function survey(array $arguments)
    {
        $survey = LcmcpTools::allowedSurvey($this->token, $arguments);
        // Straight from the database: the model may come from a cache.
        $active = App()->db->createCommand()->select('active')->from('{{surveys}}')->where('sid=:s', [':s' => (int)$survey->sid])->queryScalar();
        if ($active !== 'N') {
            throw new LcmcpToolError('Survey ' . (int)$survey->sid . ' is active. Only inactive surveys can be changed');
        }
        return $survey;
    }

    private function language($survey, array $arguments)
    {
        return LcmcpTools::surveyLanguage($survey, $arguments);
    }

    private function group($survey, array $arguments)
    {
        $gid = LcmcpTools::integer($arguments, 'group_id', null, 1, PHP_INT_MAX);
        $group = QuestionGroup::model()->findByAttributes(['gid' => $gid, 'sid' => (int)$survey->sid]);
        if (!$group) {
            throw new LcmcpToolError('This survey has no group ' . $gid . '. Use get_survey or add_group');
        }
        return $group;
    }

    private function flag(array $arguments, $name)
    {
        $value = $arguments[$name] ?? false;
        if (!is_bool($value)) {
            throw new LcmcpToolError($name . ' must be true or false');
        }
        return $value;
    }

    private function surveyTexts(array $arguments)
    {
        $out = [];
        foreach (self::SURVEY_TEXTS as $name => $column) {
            if (isset($arguments[$name])) {
                $out[$column] = $name === 'title' ? self::title($arguments[$name], $name) : self::text($arguments[$name], $name, 5000);
            }
        }
        if (!isset($arguments['survey_id']) && !isset($out['surveyls_title'])) {
            throw new LcmcpToolError('title must be a non-empty text');
        }
        return $out;
    }

    private function groupTexts(array $arguments)
    {
        return (isset($arguments['name']) ? ['group_name' => self::title($arguments['name'], 'name')] : [])
            + (isset($arguments['description']) ? ['description' => self::text($arguments['description'], 'description', 5000)] : []);
    }

    private function questionTexts(array $arguments)
    {
        return (isset($arguments['text']) ? ['question' => self::text($arguments['text'], 'text', 5000, true)] : [])
            + (isset($arguments['help']) ? ['help' => self::text($arguments['help'], 'help', 5000)] : []);
    }

    private function lists(array $arguments)
    {
        return (isset($arguments['answer_options']) ? ['answer_options' => self::items($arguments['answer_options'], 'answer_options', 5)] : [])
            + (isset($arguments['subquestions']) ? ['subquestions' => self::items($arguments['subquestions'], 'subquestions', 20)] : []);
    }

    private function named(array $arguments, array $names, $language)
    {
        return implode(', ', array_intersect($names, array_keys($arguments))) . ' (' . $language . ')';
    }

    /** Save a record; a rule of LimeSurvey that refuses it becomes an answer the model can act on. */
    private function store($record, array $values)
    {
        foreach ($values as $name => $value) {
            $record->$name = $value;
        }
        if (!$record->save()) {
            $errors = array_merge([], ...array_values($record->getErrors()));
            if (!$errors) {
                throw new RuntimeException(get_class($record) . ' was not saved');
            }
            throw new LcmcpToolError(LcmcpFields::plain(implode(' ', $errors), 500));
        }
    }

    /** Replace texts, but never formatting, pictures or placeholders somebody added in LimeSurvey. */
    private function replace($record, array $texts)
    {
        if (!$texts) {
            throw new LcmcpToolError('Nothing to change was given');
        }
        foreach (array_keys($texts) as $column) {
            if (!self::replaceable($record->$column)) {
                throw new LcmcpToolError('The present text has formatting or placeholders added in LimeSurvey, which would be lost. Change it there');
            }
        }
        $this->store($record, $texts);
    }

    /** LimeSurvey 6 keeps ranked items as answer options, LimeSurvey 7 as subquestions. */
    private function mergeLists($survey, $question, array $lists, $language)
    {
        if ($question->type === 'R' && isset($lists['answer_options']) && !QuestionType::modelsAttributes('en')['R']['answerscales']) {
            $lists = ['subquestions' => $lists['answer_options']];
        }
        foreach ($lists as $list => $items) {
            $answers = $list === 'answer_options';
            $model = $answers ? Answer::model() : Question::model();
            $rows = $model->findAllByAttributes($answers ? ['qid' => $question->qid, 'scale_id' => 0] : ['parent_qid' => $question->qid, 'scale_id' => 0]);
            $known = [];
            $order = -1;
            foreach ($rows as $row) {
                $known[$answers ? $row->code : $row->title] = $row;
                $order = max($order, (int)($answers ? $row->sortorder : $row->question_order));
            }
            foreach ($items as [$code, $text]) {
                $row = $known[$code] ?? null;
                if ($row) {
                    $where = ($answers ? ['aid' => $row->aid] : ['qid' => $row->qid]) + ['language' => $language];
                    $label = $answers ? AnswerL10n::model()->findByAttributes($where) : QuestionL10n::model()->findByAttributes($where);
                    if (!$label) {
                        throw new LcmcpToolError($list . ' ' . $code . ' has no text in the language ' . $language . ' yet. Add it in LimeSurvey first');
                    }
                    $this->replace($label, [$answers ? 'answer' : 'question' => $text]);
                    continue;
                }
                if (count($known) >= self::MAX_ITEMS) {
                    throw new LcmcpToolError('A question can have up to ' . self::MAX_ITEMS . ' ' . $list . ' here');
                }
                $row = $answers ? new Answer() : new Question();
                if ($answers) {
                    $row->qid = (int)$question->qid;
                    $this->store($row, ['code' => $code, 'sortorder' => ++$order, 'assessment_value' => 0, 'scale_id' => 0]);
                } else {
                    $row->sid = (int)$survey->sid;
                    $row->gid = (int)$question->gid;
                    $row->parent_qid = (int)$question->qid;
                    $row->type = 'T';
                    $this->store($row, ['title' => $code, 'other' => 'N', 'mandatory' => 'N', 'encrypted' => $question->encrypted, 'question_order' => ++$order, 'scale_id' => 0, 'relevance' => '1']);
                }
                $known[$code] = $row;
                foreach ($survey->allLanguages as $each) {
                    $label = $answers ? new AnswerL10n() : new QuestionL10n();
                    $label->{$answers ? 'aid' : 'qid'} = $answers ? $row->aid : $row->qid;
                    $label->language = $each;
                    $this->store($label, $answers ? ['answer' => $text] : ['question' => $text, 'help' => '', 'script' => '']);
                }
            }
        }
    }

    /** Condition on an earlier choice question, built only from codes that exist. */
    private function condition($survey, $rule, $groupOrder, $questionOrder)
    {
        $code = is_array($rule) ? ($rule['question_code'] ?? null) : null;
        if (!is_string($code) || array_diff(array_keys($rule), ['question_code', 'subquestion_code', 'equals'])) {
            throw new LcmcpToolError('show_if needs question_code and equals, or question_code and subquestion_code for multiple_choice');
        }
        $source = App()->db->createCommand()->select('q.qid, q.type, q.title, q.other, q.question_order, g.group_order')->from('{{questions}} q')->join('{{groups}} g', 'g.gid=q.gid')
            ->where('q.sid=:s AND q.parent_qid=0 AND q.title=:t', [':s' => (int)$survey->sid, ':t' => $code])->queryRow();
        if (!$source || $source['title'] !== $code || !preg_match('/^[A-Za-z][A-Za-z0-9]*$/D', $code)
            || [(int)$source['group_order'], (int)$source['question_order']] >= [$groupOrder, $questionOrder]) {
            throw new LcmcpToolError('show_if: question_code must be the code of an earlier question in this survey');
        }
        if (in_array($source['type'], ['M', 'P'], true)) {
            $sub = $rule['subquestion_code'] ?? null;
            $found = is_string($sub) && preg_match('/^[A-Za-z0-9]+$/D', $sub) ? App()->db->createCommand()->select('title')->from('{{questions}}')
                ->where('parent_qid=:q AND scale_id=0 AND title=:t', [':q' => $source['qid'], ':t' => $sub])->queryScalar() : false;
            if ($found !== $sub || isset($rule['equals'])) {
                throw new LcmcpToolError('show_if: a multiple_choice question needs an existing subquestion_code and no equals');
            }
            return self::relevance($code . '_' . $sub, ['Y']);
        }
        $codes = ['Y' => ['Y', 'N'], '5' => ['1', '2', '3', '4', '5']][$source['type']] ?? null;
        if (in_array($source['type'], ['L', '!', 'O'], true)) {
            $codes = App()->db->createCommand()->select('code')->from('{{answers}}')->where('qid=:q AND scale_id=0', [':q' => $source['qid']])->queryColumn();
            if ($source['other'] === 'Y') {
                $codes[] = '-oth-';
            }
        }
        if ($codes === null) {
            throw new LcmcpToolError('show_if: the earlier question must be of a list, yes_no, five_point_choice or multiple_choice type');
        }
        $values = $rule['equals'] ?? null;
        if (!is_array($values) || !$values || isset($rule['subquestion_code']) || array_filter($values, 'is_string') !== $values || array_diff($values, $codes)
            || preg_grep('/^[A-Za-z0-9-]+$/D', $values, PREG_GREP_INVERT)) {
            throw new LcmcpToolError('show_if: equals must list answer codes of ' . $code . ': ' . LcmcpFields::cut(implode(', ', $codes), 500));
        }
        return self::relevance($code, array_values(array_unique($values)));
    }

    private function log($sid, $action, $detail)
    {
        App()->db->createCommand()->insert(LcmcpTokens::LOG, ['at' => time(), 'token_id' => $this->token['id'], 'token_name' => $this->token['name'], 'sid' => (int)$sid,
            'action' => $action, 'detail' => LcmcpFields::cut($detail, 250)]);
    }
}
