# Sentinel

Notices when a student leaves an online quiz, and tells the teacher.

Sentinel is a script for quiz pages in an ordinary browser. It asks for full screen and notices when a student switches to another window or
tab. The student gets a short warning. After that the quiz is paused until a teacher allows it to continue. Nothing has to be installed on
the student's computer.

> **Sentinel is not a replacement for Safe Exam Browser (SEB) or other tools that lock the whole computer.**
>
> * It runs inside a normal web page, so it can discourage and report, but not prevent.
> * **Do not use Sentinel for high-stakes, summative or certification exams** where strict isolation of the computer is required.
> * It is meant for classroom quizzes with low to medium stakes, on students' own devices or Chromebooks, where installing software is impractical.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. An attempt is active, then warned when the student leaves the page, and active again when the student returns. It is locked when five seconds are over. A teacher can allow a locked student to go on. Submitting is possible from every state."></picture>

*Figure 1. A locked student can always submit. Only the way back into the quiz needs a teacher.*

## Design

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/table-design-dark.svg"><img src="docs/images/table-design-light.svg" width="100%" alt="Design decisions. Sentinel works in the browser only, so there is no installation; a skilled student can switch it off. It warns before locking, because some interruptions are harmless; five seconds away remain possible. It always accepts the final submission, because a false alarm must not cost a grade; a locked student can still hand in. A teacher can undo every lock, because the signs are uncertain; somebody has to watch during the quiz."></picture>

The warning is the middle one of three levels. The others only record events, or lock at once. A second tab with the quiz is always
locked at once.

## Scope

Sentinel also looks for other signs: a second screen, a virtual machine, known writing extensions, pasted text, and very regular typing. These
are indications, not proof. Each can have a harmless cause, so never judge a student by them alone.

- It cannot see a phone, a second computer or a person beside the student.
- It relies on reports from the student's own browser, which can be changed.
- A PIN written into the page can be read in its source. Use the teacher page to unlock instead.
- It blocks copy, paste and the context menu. Hidden decoy text is added to the questions. Check both with assistive technology first.

## Evidence

The repository contains no automatic tests and no record of a trial with a class. Treat Sentinel as a demonstration, and try it yourself
before you use it with students.

## Operation

To see it work, open `sentinel-demo.html` in Chrome, Edge or Firefox. The demo PIN is `4829`.

To try it with a teacher page, you need Node.js, and Python 3 for the local web server. Choose a key of your own; without
one, the script makes a new key and shows it.

```bash
PROCTOR_KEY="your-own-key" ./setup.sh node
```

Open `http://localhost:8000/proctor.html` for the teacher and `http://localhost:8000/exam-client.html` for the student. This setup is for local
trials, not for a public server. With Node.js, all records are lost when the server stops.

The [reference](docs/reference.md) covers the options of the script, the signs it looks for, the PHP version and the web interface.

## Colophon

| Version | Runs in | Server | Licence |
|:--|:--|:--|:--|
| 1.1.0 | Current browsers | Node.js, or PHP 8 with SQLite | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty.
