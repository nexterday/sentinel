# Sentinel

Notices when a student leaves an online quiz, and tells the teacher.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="A student opens another window during an online quiz. On an ordinary quiz page the teacher does not notice. With Sentinel, the page of the teacher shows that the quiz of Maya is paused."></picture>

Sentinel is a script for quiz pages in an ordinary browser. It asks for full screen and notices when a student switches to another window or
tab. The student gets a short warning. After that the quiz is paused until a teacher allows it to continue.

> **Sentinel is not a replacement for Safe Exam Browser (SEB) or other tools that lock the whole computer.**
>
> * It runs inside a normal web page, so it can discourage and report, but not prevent.
> * **Do not use Sentinel for high-stakes, summative or certification exams** where strict isolation of the computer is required.
> * It is meant for classroom quizzes with low to medium stakes, on students' own devices or Chromebooks, where installing software is impractical.

## Who installs what

- **Students** install nothing. They use Chrome, Edge or Firefox.
- **The person who builds the quiz page** adds the script `sentinel.js` to it. Sentinel is not a plugin for Moodle or another platform.
- **The person who runs the server** starts the small server that connects students and teachers, with Node.js or PHP.
- **Teachers** open the page `proctor.html` and enter a key.

## What happens when ...

Five cases with the usual settings. The screen of the student is on the left, the page of the teacher on the right. Maya is an example.

### ... a student leaves the quiz for a moment?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-moment-dark.svg"><img src="docs/images/scene-moment-light.svg" width="100%" alt="Three steps. Maya opens another window during the quiz. A warning gives five seconds to return. Maya returns in time and goes on."></picture>

**Student:** clicks *Resume Fullscreen* and goes on. **Teacher:** nothing to do. A second tab with the quiz gets no warning, it is paused at once.

### ... the student stays away?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-paused-dark.svg"><img src="docs/images/scene-paused-light.svg" width="100%" alt="Three steps. Maya does not return within five seconds and the quiz is paused. The teacher sees this, talks to Maya and clicks Unlock. The quiz goes on a few seconds later."></picture>

**Teacher:** decides. For a false alarm there is the button *False Positive*, which also raises the score of the student again.

### ... no teacher has time?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-submit-dark.svg"><img src="docs/images/scene-submit-light.svg" width="100%" alt="Three steps. The quiz of Maya is paused and the teacher is busy. Maya chooses to submit the answers as they are. The submission is accepted although the quiz is paused."></picture>

**Student:** chooses *Submit Answers As-Is*. Only the way back into the quiz needs a teacher.

### ... a computer crashes?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-crash-dark.svg"><img src="docs/images/scene-crash-light.svg" width="100%" alt="Three steps. The computer of Maya crashes, and a second computer is refused because the quiz belongs to the first one. The teacher clicks Release. Maya opens the quiz on the second computer."></picture>

**Teacher:** clicks *Release Crash*. **Your quiz page** has to bring the answers back.

### ... a student uses a phone?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-phone-dark.svg"><img src="docs/images/scene-phone-light.svg" width="100%" alt="Three steps. Maya reads the answers on a phone beside the computer. Sentinel does not notice, and the teacher page says active. Only a person in the room can see the phone."></picture>

**Teacher:** stays in the room. Sentinel cannot see a phone, a second computer or a person beside the student.

## What it cannot do

- **It cannot prove anything.** It also looks for a second screen, a virtual machine, known writing extensions, pasted text and very regular
  typing. Each can have a harmless cause, so never judge a student by these signs alone.
- **It can be switched off.** It relies on reports from the student's own browser, which a skilled student can change.
- **A PIN written into the page can be read in its source.** Use the teacher page to unlock instead.
- **It does not store answers.** The example servers accept a submission, but keep only the state and the events. Your quiz page has to save the
  answers.
- **It can get in the way.** It blocks copy, paste and the context menu. Hidden decoy text can be added to the questions, as in the example page.
  Check both with assistive technology first.

## Evidence

The repository contains no automatic tests and no record of a trial with a class. Treat Sentinel as a demonstration, and try it yourself
before you use it with students.

## Try it

**Without a server:** open `sentinel-demo.html` in Chrome, Edge or Firefox. The demo PIN is `4829`.

**With a teacher page:** you need Node.js, and Python 3 for the local web server.

1. Choose a key of your own and start both servers. Without a key, the script makes a new one and shows it.

   ```bash
   PROCTOR_KEY="your-own-key" ./setup.sh node
   ```

2. Open `http://localhost:8000/proctor.html` for the teacher and enter the key.
3. Open `http://localhost:8000/exam-client.html` for the student, in another window.

This setup is for local trials, not for a public server. With Node.js, all records are lost when the server stops.

## Read more

| You want to | Page |
|:--|:--|
| Add the script to your page | [Example](docs/reference.md#add-the-script-to-a-page), [options](docs/reference.md#options) |
| Warn only, or pause at once | [Levels](docs/reference.md#states-and-levels) |
| Know what each sign means | [Signs and their limits](docs/reference.md#signs-and-their-limits) |
| Use PHP, or write your own server | [Start](docs/reference.md#start), [web interface](docs/reference.md#web-interface) |
| Know the reasons behind it | [Design](docs/reference.md#design) |

## Colophon

| Version | Runs in | Server | Licence |
|:--|:--|:--|:--|
| 1.1.0 | Current browsers | Node.js, or PHP 8 with SQLite | [GNU GPL v3 or later](LICENSE) |

Copyright 2026 [Nexterday](https://github.com/nexterday). Provided without warranty.
