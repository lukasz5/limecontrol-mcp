# SPDX-License-Identifier: GPL-2.0-or-later
"""Synthetic survey with the question types that need different treatment, as a LimeSurvey 6 .lss file."""
from xml.sax.saxutils import escape

SID = 471201
THEMES = {"L": "listradio", "M": "multiplechoice", "N": "numerical", "S": "shortfreetext", "F": "arrays/array", "1": "arrays/dualscale",
          "R": "ranking", "K": "multiplenumeric", "D": "date", "O": "list_with_comment", "|": "file_upload", "Y": "yesno", ":": "arrays/multiflexi"}
# type, code, text, extras: other, encrypted, answers {scale: [(code, text)]}, subquestions {scale: [(code, text)]}
QUESTIONS = [
    ("L", "CITY", "<p>Your <b>city</b></p>", dict(other=True, answers={0: [("A1", "Warsaw"), ("A2", "Berlin")]})),
    ("M", "TOOLS", "Tools you use", dict(other=True, subs={0: [("SQ1", "Phone"), ("SQ2", "Laptop")]})),
    ("N", "AGE", "Age", {}),
    ("S", "NOTE", "Any comment", {}),
    ("S", "PESEL", "National ID", dict(encrypted=True)),
    ("F", "RATE", "Rate us", dict(answers={0: [("G", "Good"), ("B", "Bad")]}, subs={0: [("PR", "Price"), ("QU", "Quality")]})),
    ("1", "DUAL", "Importance and rating", dict(answers={0: [("H", "High"), ("W", "Low")], 1: [("P", "Plus"), ("I", "Minus")]}, subs={0: [("S1", "Service")]})),
    ("R", "RANK", "Order these", dict(answers={0: [("X", "Apple"), ("Z", "Pear")]})),
    ("O", "WHY", "Choose and explain", dict(answers={0: [("C1", "First"), ("C2", "Second")]})),
    ("Y", "AGAIN", "Would you return?", {}),
    ("D", "BORN", "Date of birth", {}),
    (":", "GRID", "Numbers", dict(subs={0: [("R1", "Row")], 1: [("C1", "Column")]})),
    ("|", "FILE", "Attachment", {}),
]


def table(name, rows):
    fields = list(rows[0])
    out = f"<{name}><fields>" + "".join(f"<fieldname>{f}</fieldname>" for f in fields) + "</fields><rows>"
    for row in rows:
        out += "<row>" + "".join(f"<{k}>{escape(str(v))}</{k}>" for k, v in row.items()) + "</row>"
    return out + f"</rows></{name}>"


def lss(sid=SID, title="Synthetic survey"):
    questions, subs, texts, answers, answer_texts = [], [], [], [], []
    qid, aid = 5000, 9000
    for order, (kind, code, text, extra) in enumerate(QUESTIONS):
        qid += 1
        parent = qid
        base = dict(sid=sid, gid=50, type=kind, preg="", mandatory="N", same_default=0, question_theme_name=THEMES[kind], modulename="", same_script=0, relevance="1")
        encrypted = "Y" if extra.get("encrypted") else "N"
        questions.append(dict(qid=qid, parent_qid=0, title=code, other="Y" if extra.get("other") else "N", encrypted=encrypted, question_order=order, scale_id=0, **base))
        texts.append(dict(qid=qid, language="en", question=text, help="", script=""))
        for scale, items in extra.get("subs", {}).items():
            for position, (sub, label) in enumerate(items):
                qid += 1
                subs.append(dict(qid=qid, parent_qid=parent, title=sub, other="N", encrypted=encrypted, question_order=position, scale_id=scale, **{**base, "type": "T", "question_theme_name": ""}))
                texts.append(dict(qid=qid, language="en", question=label, help="", script=""))
        for scale, items in extra.get("answers", {}).items():
            for position, (option, label) in enumerate(items):
                aid += 1
                answers.append(dict(aid=aid, qid=parent, code=option, sortorder=position, assessment_value=0, scale_id=scale))
                answer_texts.append(dict(id=aid, aid=aid, answer=label, language="en"))
    settings = dict(sid=sid, gsid=1, admin="Synthetic", adminemail="admin@example.invalid", anonymized="N", format="A", template="fruity_twentythree", language="en",
                    additional_languages="", datestamp="Y", ipaddr="Y", refurl="Y", usecookie="N", allowsave="N", allowprev="N", showwelcome="N", active="N")
    parts = [("answers", answers), ("answer_l10ns", answer_texts), ("groups", [dict(gid=50, sid=sid, group_order=0, randomization_group="", grelevance="1")]),
             ("group_l10ns", [dict(gid=50, group_name="Main group", description="", language="en")]), ("questions", questions), ("subquestions", subs),
             ("question_l10ns", texts), ("surveys", [settings]),
             ("surveys_languagesettings", [dict(surveyls_survey_id=sid, surveyls_language="en", surveyls_title=title, surveyls_description="", surveyls_welcometext="",
                                                surveyls_endtext="", surveyls_dateformat=1, surveyls_numberformat=0)])]
    return ('<?xml version="1.0" encoding="UTF-8"?><document><LimeSurveyDocType>Survey</LimeSurveyDocType><DBVersion>636</DBVersion><languages><language>en</language></languages>'
            + "".join(table(name, rows) for name, rows in parts) + "</document>").encode()
