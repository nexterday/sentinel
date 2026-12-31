# Sentinel: reference

## Files

| File | Content |
|:--|:--|
| `sentinel.js` | The script for the quiz page, without dependencies |
| `sentinel-demo.html` | Demonstration in one file, without a server |
| `exam-client.html` | Example of a quiz page connected to a server |
| `proctor.html` | Page for teachers: list of attempts, unlock and release |
| `server.js` | Server in Node.js, keeps its data in memory |
| `receiver.php` | Server in PHP 8 with SQLite, creates its database outside of this folder |
| `schema.sql` | The tables of the SQLite database |
| `setup.sh`, `Makefile` | Start the servers for a local trial |

## Start

| Command | Starts |
|:--|:--|
| `./setup.sh node` or `make node` | `server.js` on port 3000 and a web server for the pages on port 8000 |
| `./setup.sh php` or `make php` | `receiver.php` on port 8080, which also serves the pages |
| `./setup.sh sandbox` or `make sandbox` | Only the web server for the pages |
| `make clean` | Deletes a database that an earlier version left in this folder |

There is no default key. `setup.sh` prints a new one at every start, unless you set `PROCTOR_KEY` yourself. Enter the address of the server
and the key in `proctor.html`, and the address of the server in `exam-client.html`.

The database of the PHP version lies in the temporary folder of the system. `SENTINEL_DB` sets another path; choose one that no web server
publishes. The Node.js version accepts only calls from the same computer, unless `HOST` is set.

These servers are made for local trials. Do not put them on the internet as they are.

## Add the script to a page

```html
<script src="sentinel.js"></script>
<script>
  const sentinel = new Sentinel({
    tier: 2,
    onEvent: (evt) => console.log('[Sentinel]', evt),
    onHeartbeat: (state) => { /* send to /api/sentinel/heartbeat */ },
    onSubmitRequest: () => document.getElementById('exam-form').submit()
  });

  async function launchExam() {
    const check = await sentinel.preflight();
    if (!check.passed) {
      alert('Environment check failed: ' + check.warnings.join(', '));
      return;
    }
    await sentinel.start();
  }
</script>
```

Call `launchExam()` from a click, because browsers allow full screen only then.

## Options

| Option | Default | Meaning |
|:--|:--|:--|
| `tier` | `2` | `1` records only, `2` warns and then locks, `3` locks at once |
| `gracePeriodSeconds` | `5` | Time to return in tier 2 |
| `heartbeatIntervalMs` | `5000` | Time between two calls of `onHeartbeat` |
| `enforceFullscreen` | `true` | Ask for full screen and notice when it ends |
| `enforceSingleSession` | `true` | Lock when the quiz is open in a second tab |
| `detectVM` | `true` | Look for signs of a virtual machine |
| `aiDefense` | `true` | Remove foreign overlays, block copy and paste, watch the typing rhythm |
| `probeExtensions` | `true` | Look for known browser extensions |
| `extensionSignatures` | five extensions | List of extensions to look for |
| `obfuscateTextSelector` | none | Questions that get hidden decoy text |
| `promptCanaryText` | none | Hidden text that can turn up in a copied answer |
| `roomPin` | none | PIN to unlock on the page. It can be read in the source of the page |
| `onEvent`, `onHeartbeat`, `onLock`, `onUnlock`, `onSubmitRequest` | none | Functions of your page |

## States and levels

<picture><source media="(prefers-color-scheme: dark)" srcset="images/figure-1-dark.svg"><img src="images/figure-1-light.svg" width="100%" alt="Figure 1. An attempt is active, then warned when the student leaves the page, and active again when the student returns. It is locked when five seconds are over. A teacher can allow a locked student to go on. Submitting is possible from every state."></picture>

*A locked student can always submit. Only the way back into the quiz needs a teacher.*

The warning is the middle one of three levels, set with `tier`. The others only record events, or lock at once. A second tab with the quiz is
always locked at once.

## Design

<picture><source media="(prefers-color-scheme: dark)" srcset="images/table-design-dark.svg"><img src="images/table-design-light.svg" width="100%" alt="Design decisions. Sentinel works in the browser only, so there is no installation; a skilled student can switch it off. It warns before locking, because some interruptions are harmless; five seconds away remain possible. It always accepts the final submission, because a false alarm must not cost a grade; a locked student can still hand in. A teacher can undo every lock, because the signs are uncertain; somebody has to watch during the quiz."></picture>

## Signs and their limits

| Sign | How it is found | Limit |
|:--|:--|:--|
| Second screen | `screen.isExtended` | Not every browser reports it |
| Virtual machine | Name of the graphics driver, `navigator.webdriver` | Thin clients and software drivers look the same. A teacher can waive it |
| Extension | Request for a known file of the extension | Only the listed ones, and only if the extension allows the request |
| Overlay | New elements with a shadow root, an unknown tag or a very high position | Closed shadow roots are not seen. Harmless tools can be removed |
| Automatic typing | 25 keystrokes in a very even rhythm | An uneven rhythm is not noticed |
| Window left | Focus, visibility, full screen and window width | A second device is not noticed |

Only a second screen stops the check before the start. The other signs are warnings. Questions with H5P, GeoGebra or Desmos may use full
screen of their own without a lock.

Each sign lowers a score that begins at 100. The points are fixed in the script and are not based on a study.

## Web interface

Both servers offer the same addresses.

| Method | Address | Access | Purpose |
|:--|:--|:--|:--|
| `POST` | `/api/sentinel/session/bind` | session token | Ties an attempt to one browser. Another one gets the status 409 |
| `POST` | `/api/sentinel/event` | session token | Records an event. `SESSION_LOCKED` locks the attempt on the server |
| `POST` | `/api/sentinel/heartbeat` | session token | Reports that the page is open, and returns a pending unlock |
| `POST` | `/api/sentinel/submit` | session token | Status 423 while locked, except with `isFinalSubmit: true` |
| `GET` | `/api/sentinel/proctor/sessions` | `X-Proctor-Key` | Lists the attempts |
| `POST` | `/api/sentinel/proctor/action` | `X-Proctor-Key` | `unlock`, `dismiss_false_positive`, `waive_vm` or `release_session` |

`release_session` frees an attempt after a crash, so the student can go on with another device. A wrong or missing token gets the status 409, a
wrong key 401.
