# Member types and SMS login: decisions

Calls made while building `2026-12-26-member-types-sms.md`, and what each costs if it's wrong.

| Decision | Cost if wrong |
|---|---|
| Asked for a simpler credit system, credit became one switch per member and one limit for the whole club (₹2,000 at first, in Booking rules). | A regular who needs a higher limit raises it for everyone; limits per person would have to come back. |
| "Allow anyway" is gone. The owner raises the limit or switches credit on instead. | One more step for the owner in a rare case. |
| **On credit** only shows for a member who has it. | Staff who expect it have to ask the owner to switch it on. |
| Anyone approved before who isn't a member loses credit until they are one. | The owner makes them a member once. |
| **Make member** in the owner pages also asks for the type and credit, so it is one step. | None. |
| Fast2SMS's documentation couldn't be opened from the build machine; the format comes from search summaries. | The first real SMS may need a small fix. `php artisan sms:test` shows why it failed. |
| Balances are read with a lock when a bill goes on credit. Two bills paid at the same moment could pass the limit together on MySQL; proved with two processes, then fixed. | None. |

The website and the club PC app have to be updated together: an older app on the PC would keep using the old credit approvals.

The final review was a self-review by the author, not a fresh reviewer.
