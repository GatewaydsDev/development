<?php

/*
| Daily security practice.
|
| questions_per_day is clamped to 3–5. The default of 4 asks one scenario
| from each topic: email, quote, drawing, and access.
|
| A person qualifies after minimum_quizzes completed daily quizzes (clamped
| to 5–7) at mastery_percent or better (clamped to 80–85), once every topic
| has appeared. Qualified people are not blocked. An administrator can reset
| training, and a qualified person can start one optional refresher a day.
*/

return [
    'questions_per_day' => 4,
    'minimum_quizzes' => 6,
    'mastery_percent' => 85,
    'topics' => ['email', 'quote', 'drawing', 'access'],
];
