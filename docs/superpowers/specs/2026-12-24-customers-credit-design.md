# Customers and credit: design (step 4)

> Changed later: credit is one switch per member with one limit for the club. See `2026-12-26-member-types-sms-design.md`.

Date: 2026-12-24. Builds on the main design (2026-12-11), the local hub (2026-12-16) and the admin
panel (2026-12-17). Lines marked **[my call]** were not discussed; change any of them.

## 1. Why

Regulars run a tab, as clubs do in a notebook. The club wants them to keep doing that without
losing track of the money, and wants to know who its walk-in customers are.

## 2. Goals

- Staff can enter a walk-in's mobile number; the club builds up that customer's history.
- **Only customers the owner has approved** can put a bill on credit, up to the owner's limit. The
  owner's login can override both.
- The club always knows what each person owes, and every rupee repaid.
- All counter actions work with the internet down.
- The cash drawer and the GST invoices stay correct.

**Not in this step:** customer logins or balances shown online, reminders by WhatsApp (step 7),
loyalty points, memberships, interest, advance deposits or a wallet.

**Failure even if it works:** a repayment that never reaches the drawer count, a balance that
differs between the counter and the owner pages after both are online, or staff giving credit the
owner didn't allow.

## 3. Approaches

| Approach | Verdict |
|---|---|
| **Credit is a way of paying a bill, and each customer has an account of charges and repayments** | Chosen [my call]. The invoice is issued and numbered as usual, and the balance is the sum of the account |
| The bill stays unpaid until the customer settles | Ruled out: the invoice number and GST are fixed when the bill is closed, and part-payments across several bills get tangled |
| A separate list of debts, not tied to bills | Ruled out: it can disagree with the bills |

## 4. Customers

- **Entering a number.** The start sheet gets a mobile number box beside the name. It's optional.
  A known number fills in the name and shows one line: "8 visits · owes ₹450 · 1 no-show". A new
  number creates the customer.
- **Later.** The number can also be added or changed on an open bill and on the payment sheet, which
  covers café-only bills. A checked-in booking already carries its customer.
- **A visit** is one paid bill with that customer on it [my call]. The club PC keeps bills for 90
  days, so its visit count covers the last 90 days and says so; the owner pages count all of them.
- **One customer per mobile number.** Customers are shared between clubs, as now. Approval, limit and
  balance belong to one club [my call].

## 5. Credit

### 5.1 Approval
The owner turns on "Can play on credit" for a customer and sets a limit in rupees, in the owner
pages only [my call]. Turning it off stops new credit; what's owed stays owed.

### 5.2 Paying a bill on credit
- **On credit** sits beside Cash, UPI and Card. It can be one half of a split.
- It needs a customer with a number on the bill.
- It is refused if the customer isn't approved, or if what they owe plus this amount is over the
  limit. The message says which, and how much room is left.
- **Owner override:** signed in as the owner, the same button asks "Allow anyway?". The activity log
  records it.
- The invoice lists "On credit ₹300" among the payments. It never shows the customer's total balance.

### 5.3 Repayments
- On the counter, open the customer and press **Take payment**: an amount, and cash, UPI or card.
- The amount can't be more than is owed [my call].
- A repayment isn't tied to a particular bill; it lowers the balance.
- The same login can undo it within 10 minutes, unless a cash count has already taken it in. These
  are the rules for a paid-out.
- The owner can record a repayment made directly to them, in the owner pages. Cash recorded there
  doesn't enter the drawer [my call].

### 5.4 Write-offs
The owner writes off all or part of a balance, with a reason, in the owner pages.

### 5.5 Cancelled bills
Cancelling a bill that was on credit takes its credit amount back off the account. If the customer
had already repaid it, the account shows **the club owes ₹X**; the next credit bill uses that up, or
staff refund it with Pay out cash and the owner records it on the account [my call].

### 5.6 The account
An append-only list per customer and club: charge, repayment, write-off, cancellation, refund.
Each has an amount, when, who, and the bill or note. The balance is the sum. Nothing is ever
edited. The one removal is undoing a counter repayment inside its 10 minutes, and the activity log
keeps a record of it.

## 6. Money elsewhere

- **Takings:** a credit bill counts in takings on the day of the bill, as today. "Credit" appears
  beside cash, UPI and card. **Credit collected** (by method) and **written off** are shown
  separately and are not added to takings.
- **GST report:** unchanged. The invoice was issued when the bill was closed.
- **Cash drawer:** the expected cash is float + cash sales + **cash repayments** − paid-outs. The
  cash count shows the repayments on their own line and keeps the figure.

## 7. Screens

**Counter**
- A **Customers** button: search by number or name. The list opens with those who owe, largest first.
- A customer's sheet: visits, last visit, spend, no-shows, limit, what they owe, their last entries,
  and **Take payment**.

**Owner pages**
- **Customers:** name, number, visits, last visit, owes, limit. Filter: owes money, approved.
- **One customer:** history and account; allow credit or change the limit; record a repayment; write
  off; delete their details.
- **Home:** "Owed to the club ₹X · N people".
- **Takings:** the credit figures of section 6, in the CSV too.

## 8. Offline and sync

- The PC gets **every** customer, approval and account entry, and never prunes customers or account
  entries.
- New customers, charges and repayments made on the PC go up; owner repayments and write-offs come
  down.
- The limit is checked against what the PC knows. Offline, it may not have heard of a repayment made
  to the owner, so it errs towards refusing.
- Customers get an id that travels with them [my call], so a changed or removed name reaches the PC.
  If both sides added the same number while apart, they merge into one, keeping the website's record.

## 9. Privacy

- The privacy notice also covers numbers taken at the counter, and the record of money owed.
- Customers are still anonymised 12 months after their last visit or booking, **except while they
  owe money or the club owes them**.
- The owner can delete a customer's details only when the balance is zero. Invoices keep their copy
  of the name. The account entries stay, against "Removed".
- Staff see the customer list on the counter. There is no export of numbers [my call].

## 10. Edge cases

- ₹0 and negative repayments are refused.
- A customer with no name is shown by their number.
- Changing the customer on an open bill is allowed; on a paid bill it isn't.
- Existing payments, bills and reports keep working with no customer on them.

## 11. Testing

Automated tests for the limit, the override, the balance, the drawer and the sync in both
directions, including a PC that was offline. A phone-size browser check of a credit bill and a
repayment.

## 12. Left to the builder

Table and class names, and the exact wording of messages not quoted here.
