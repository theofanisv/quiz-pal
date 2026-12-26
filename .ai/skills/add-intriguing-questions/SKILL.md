---
name: add-intriguing-questions
description: "Use when the owner asks for more, new or better quiz questions for QuizPal's built-in bilingual bank (database/data/questions), or for a new themed question category, e.g. \"add 40 more questions\", \"more food questions\", \"make a Weird but True category\", \"/add-intriguing-questions 30 music\". Not for reported questions and not for the Open Trivia DB snapshot."
argument-hint: "[how many] [category slugs, or a new category name]"
---

# Add intriguing questions

Friends play QuizPal together, out loud, on their phones. A good question makes the group argue before the answer and
laugh or say "no way!" after it. School facts (capital of Greece, symbol for gold) fill many of the older questions in
the bank: match the bank's format, not its average.

**Defaults:** 30 questions spread evenly over the existing categories. Create a new category only when the owner names
one. The owner reviews after the commit, so steps 3 and 5 are the only safety net.

## 1. Know what is already there

```bash
jq -r '.category.slug as $c | .questions[] | "\($c) | \(.text.en) | \(.answers.en[.correct])"' database/data/questions/*.json
```

A new question must not repeat a **fact** from any category, even in other words. The tests only catch identical text.

Optional hint of what players enjoy: `quiz:question-likeness --min-plays=3 --limit=20` on production, read-only,
connecting the way the `review-reported-questions` skill does. With few plays it says nothing, so ignore it then.

## 2. Draft twice as many as you need

Mix these four kinds. In the final set none is above 40%:

| Kind | Example from the bank (correct answer in bold) |
| --- | --- |
| Surprising fact | What shape is wombat poop? Balls, **Cubes**, Pyramids, Rings |
| Hidden origin | What were the inventors of bubble wrap trying to make? A raincoat, **Wallpaper**, A mattress, A pool cover |
| Mind-bending comparison | Which of these is the oldest? The Aztec Empire, Machu Picchu, The Ottoman Empire, **The University of Oxford** |
| People and daily life | What did a 1970s ad campaign turn into Japan's Christmas meal? Sushi, Roast turkey, **Fried chicken**, Pizza |

A question that gets in has all of these:

- **Retellable:** someone would tell a friend the answer tomorrow.
- **Arguable:** a player who never studied the topic can still reason towards an answer. Naming an obscure person, year
  or place is recall, not reasoning.
- **Tempting wrong options:** at least one is what most people would say. All four are the same sort of thing, with
  similar length and detail, so nothing gives the answer away. Closed sets (countries, materials, dates) are easier to
  rule out in step 3 than open ones (things an astronaut might smuggle).
- **At home in both languages:** it works for Greek and international players, with no English wordplay or acronyms.
- **Still true in five years:** no "currently", no standing records, no rankings that move.
- **Quick to read:** question up to 90 characters in English and 100 in Greek, answers up to 30 and 35.

Vary the position of the right answer, and set `difficulty`: 1 when most of a group would get it, 2 for about half, 3
for few.

## 3. Fact-check all four options

Drop the drafts that clearly miss the bar first. For each one left, **open** a reliable page and settle the three things
below. Wikipedia counts, a search summary doesn't. Many news and magazine sites block automated reading: when one does,
use another source instead of retrying.

1. The marked answer is right. Keep the link: players see it after the reveal, so prefer a page that states the answer
   outright over one that only gives half of a comparison. It must be `https`.
2. Each of the other three is wrong. "Very likely wrong" fails: swap the option for one you can rule out.
3. It is not a popular myth. Search the claim together with "myth" or "debunked". Surprising facts are the ones most
   often repeated without being true.

Mixed evidence means the question goes, however good it is. "Which fingernail grows fastest?" looks safe (the middle
finger, say most articles) until a 2024 study measures the thumb and index finger as faster.

## 4. Write the explanation and the Greek

After the reveal players see one line under the answers, with the link below it. Write it for every question:

- One or two short sentences, up to 125 characters in English and 160 in Greek.
- It says **why**, or adds the detail people will retell. It doesn't just repeat the answer.
- Every number, date, name and "only" or "first" in it is on the linked page. Look each one up there; memory is not
  enough.
- It never casts doubt on the marked answer. When pages disagree, open the original source: Wikipedia said Hero's coin
  machine gave "wine or holy water", his own text says water. If that doesn't settle it, drop the question.

| Question | Line |
| --- | --- |
| Which of these is closest in time to Cleopatra? **The first Moon landing** | Cleopatra was born about 2,500 years after the Great Pyramid was built, but only 2,000 years before the Moon landing. |
| What were the first basketball hoops? **Peach baskets** | The first basket still had its bottom, so someone had to fetch the ball after every score. |

Then write all the Greek the way a Greek would say it.

Translate the meaning, then reread it alone. Follow the bank: «quotes», `;` as the question mark, `1.440` and `42,195`,
units like `χλμ`, titles and names the way Greeks know them. `answers.el[i]` translates `answers.en[i]`, and each
one answers the question in the right case and with the right article (Τι σχήμα έχουν…; **Κύβου**, not Κύβοι).

## 5. Have someone else answer it

Write the drafts to the scratchpad as category files, then strip the answers into a folder of their own:

```bash
mkdir -p blind && jq 'del(.questions[] | .correct, .difficulty, .explanation, .source_url)' drafts.json > blind/questions.json
```

Give the blind file to a fresh agent, one per 25 or so questions, without your answers, sources or doubts, and tell it
to open no other file in the scratchpad or the repository. Ask for these per question: the right option with a source
it opened, any other option that could also be defended, whether the claim is disputed or dated, whether the Greek
says the same thing and sounds natural, and a 1–5 score for "I would tell a friend this".

When its answers are in, send the same agent the explanations with their links. It opens each page and says which
claims the page doesn't support, and where the Greek line differs from the English or sounds unnatural.

Fix or replace every question where the agent picked another option, could defend a second one, or scored it 1 or 2.
Replacements, new options and changed claims go through steps 3 to 5 again. Smoother wording doesn't.

If more questions pass than you need, keep the highest scores while the four kinds stay balanced.

## 6. Save, validate, commit

Append to `database/data/questions/<nn>-<slug>.json` as text, in the three-line shape below. Don't re-serialize the
file, and leave the existing questions alone.

```json
        { "text": { "en": "What shape is wombat poop?", "el": "Τι σχήμα έχουν τα κακά του γουόμπατ;" },
          "answers": { "en": ["Balls", "Cubes", "Pyramids", "Rings"], "el": ["Μπάλας", "Κύβου", "Πυραμίδας", "Δαχτυλιδιού"] }, "correct": 1, "difficulty": 2,
          "explanation": { "en": "…", "el": "…" }, "source_url": "https://www.livescience.com/why-wombats-have-cubed-poop.html" }
```

`correct` counts from 0. Players see the answers in a new order every round. The importer rejects an explanation
without a link, a link without an explanation, or either language missing.

A **new category** is a new file with the next number, a new `slug` and `order`, and its name in both languages. Give it at
least 30 questions, because a game can have 30 rounds.

```bash
php83 artisan quiz:import-questions <each changed file>
php83 artisan test --compact tests/Feature/Actions/Questions/ImportQuestionsTest.php tests/Feature/Database/QuestionSeederTest.php
```

Another session may be working in this checkout: look at `git log --oneline -3` and `git status --short` first, and stage
the JSON files by path. The commit message says how many questions went where.
**Don't push or deploy** unless the owner asks.

## 7. Report

One table per category: English, Greek, correct answer, the English explanation, source. Say how many drafts were dropped
in steps 3 and 5, and name anything you are less than sure about. Then invite the owner to name the ones to take out:

- **Commit not on `origin/main` yet:** delete those questions from the file. The local database keeps their rows.
- **Already on `origin/main`:** rewrite them into better ones with `"replaces": "<old English text>"`. The importer never
  deletes rows, so a deleted question would stay in the production database.
