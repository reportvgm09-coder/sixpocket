# Customers and credit: decisions made during the build

Calls made while building step 4, each with what it costs if wrong. The final review was the author's own, not a fresh reviewer's.

- **Task 3:** repayments/write-offs/refunds lock the customer row, not the account row — an override charge can leave no account row to lock — none
- **Task 4:** HubPruneTest expected a customer with no booking to be pruned; now expects it kept — spec: the PC never prunes customers — PC database grows by one small row per customer
- **Task 4:** three SyncApiTest expectations updated for the new customer rows in the change log and outbox — customers now travel — none
- **Task 4:** a pulled account entry whose login the PC doesn't hold is stored with no login — otherwise the foreign key stops the whole sync — the PC doesn't show who made that entry
- **Task 6:** a paid bill refuses with the counter's existing 'This bill has already been paid.' instead of the plan's 'This bill is closed.' — one message for one situation — none
- **Task 8:** the repeated-tap test in the sheet checks the second tap finds an empty box; the same-token case is pinned in Task 3's test (the token is a locked property a test can't replay) — none
- **Task 9:** added a 'Credit repaid' column to the owner's cash counts — spec: the count shows repayments on their own line — one extra column
- **Task 10:** updated TakingsReportTest's methods expectation for the new 'credit' key — spec adds credit as a payment method — none
- **Task 11:** counter top bar now wraps at any width (the 5th button pushed 640–1024px screens sideways) and phones show the four pay buttons two by two — found in the browser — none
- **Task 11:** owner's customers list shows the number under the name and "Owes" beside it, not as separate columns in the spec's order — a phone hid "Owes" off-screen — column order differs from the spec

## Found in review and fixed

- customers:prune ran on the club PC, which keeps only 90 days, and would have removed regulars and pushed "Removed" to the website — PrivacyTest "leaves the cleanup to the website" RED→GREEN, suite 600/601 (1 skip)
- activity log showed money in paise ("limit paise: 200000") — CustomersPageTest "shows money in the activity log in rupees" RED→GREEN, suite 600/601 (1 skip); also removed a doubled docblock on Bill::customer
