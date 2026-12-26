# WhatsApp and members: decisions made while building

| Decision | Why | Cost if wrong |
|---|---|---|
| Work stayed on the repository's default branch. | The session was set up that way. | None. |
| Numbers stay stored as +91XXXXXXXXXX, not 10 digits. | The rest of the system does so. | None. |
| The members code (task 2) was written before its tests. | A slip. Three guards were then broken on purpose, and the tests caught each. | None. |
| Meta's formats follow search summaries of its documentation. | Its site isn't reachable from the build machine. | Meta would refuse every message, visibly: the first test message shows it. |
| The reminder gives the date, not "today", and the cancel text is neutral. | A 12:30 AM booking is reminded the evening before; staff also cancel when a customer asks. | Wording only. |
| A failure that affects everyone stops login codes for 2 minutes, even one that won't pass by itself. | Nobody can get a code then. | None. |
| The 200-a-day limit counts only codes really sent. | Strangers' numbers can't use it up. | None. |
| Signing in opens My account, not the page the member came from. | It has a large Book a table button. | One extra tap. |
| The times messages were switched on do travel to the club PC. | Its phone booking form shows "Send on WhatsApp" only when messages are on. | None. |
| Someone who replies START while a booking is waiting gets its confirmation then. | They were never told. | One late but correct message. |
| STOP and START are followed even if they arrive up to 8 days late. | WhatsApp repeats what it couldn't deliver; a lost STOP is worse than a late one. | None. |
| Someone whose number WhatsApp hides is answered by their WhatsApp user id. | Meta's documentation says so. | Their STOP still counts, but isn't answered. |
| `booking-flow.mjs` wasn't changed. | `member-flow.mjs` covers booking with only a number. | None. |

Final review: self-review by the author (no subagent was asked for). It found nothing that had to be fixed. The browser check had already found one bug: the Messages page kept its old counts after a test message.

Deferred:

- A club PC with an older app can't take in the new members table. Install the new app on the PC when the website is updated.
- Someone who replied STOP, had their details deleted, and later books again counts as a new customer and gets messages.
- On the owner's login at phone width, "Sign out" and "Close app" overlap in the PC app's top bar. It predates this step.
