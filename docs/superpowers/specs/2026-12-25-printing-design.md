# Printed bills and kitchen slips (step 5): design

Date: 2026-12-25. Approved in conversation: a **Send to kitchen** button (option A).

## 1. Intent

Customers get a paper GST bill at the counter, and whoever makes the food gets a
slip saying what to make and for whom. Both work without internet.

Today the club PC's **Print** button opens the bill on the website in a browser,
so it fails offline, and nothing at all reaches the kitchen.

**Goals**

- One tap prints the bill on an 80 mm printer, online or not.
- One tap prints the new café items as one kitchen slip.
- A slip that didn't print is never silently lost.

**Not goals:** a kitchen screen, stock, ordering from a customer's phone, opening
a cash drawer, and printing from the website or a staff phone.

**What would make this a failure:** the kitchen making something twice, or not
at all, with the counter showing all is well.

## 2. Approaches

| Way | Trade-off | |
|---|---|---|
| The desktop app prints a page straight to a named Windows printer | Works with any printer Windows has, USB or network. The app only learns whether Windows accepted the job. | **Chosen** (the hub design already chose the desktop app for this) |
| Send printer commands (ESC/POS) to the printer | Sharper text and it can read the paper-out state, but needs a printing library and depends on the printer model. | Rejected |
| The browser's print dialog | No new code, but a pop-up every time and one default printer. | Rejected |

## 3. Where it works

Printing and **Send to kitchen** exist only in the desktop app (`SIXPOCKET_MODE`
= `hub`). The website's counter is unchanged: its **Print** button still opens
the invoice page, and it shows nothing about the kitchen.

## 4. Setting up printers

A **Printers** button on the counter opens a sheet: a list of the printers
Windows knows for **Bills** and for **Kitchen slips**, and a **Test print** for
each. One printer may do both. Any club login can change it. The choice is kept
on the PC only.

With no bill printer chosen, **Print** says "Choose a bill printer first." With
no kitchen printer chosen, **Send to kitchen** says the same for the kitchen.

## 5. The bill

- **Print** on a paid or cancelled bill prints the same content as the invoice
  page (seller, GSTIN, invoice number, lines with HSN/SAC and rate, discount,
  GST by rate, round off, total, how it was paid), laid out for 80 mm paper.
  A cancelled bill says **CANCELLED**.
- It prints when tapped, not by itself on payment. Tap again for another copy.
- An open bill has no invoice number and can't be printed.

## 6. Kitchen slips

**What goes to the kitchen.** Each café menu category has a switch, **Sent to
the kitchen**, on by default. The owner turns it off for things handed over at
the counter, such as bottled drinks.

**Sending.** An item is *unsent* until it has been on a slip. The bill shows how
many are unsent, marks those lines, and offers **Send to kitchen** with an
optional one-line note ("less spicy"). One tap makes one slip with every unsent
item. Adding more later prints only the new ones. It works on open and paid
bills, so a café customer can pay first.

**The slip:** large type; a slip number that starts again at 1 each business
day; the table (or "Café") and the customer's name when known; quantities and
item names; the note; the time and who sent it. No prices.

**Cancelling.** Removing an item that was already sent prints a **CANCEL** slip
for it straight away. Removing an unsent item prints nothing. Cancelling a paid
bill prints nothing: tell the kitchen.

**Reminders.** Unsent items don't block payment. The payment area says
"2 items not sent to the kitchen" next to the Send button.

**Reprint.** **Print again** on a bill reprints its last slip, marked **COPY**.

## 7. When printing fails

The slip is saved before it is printed. If Windows refuses the job, or the
printer is missing or doesn't answer within 15 seconds, the counter shows a
banner, "Kitchen slip 12 didn't print", with **Try again** and **Dismiss**
(for when staff have told the kitchen). It stays until one of the two. A bill
that didn't print shows a message; tap Print again.

**The limit:** the counter knows when Windows refused the job. It does not know
that a printer ran out of paper after accepting it.

## 8. Data

- `bill_lines.sent_qty` (how many of this line have been sent). It travels with
  the line in the sync, so both databases get the column.
- `menu_categories.kitchen` (on by default). It copies down to the PC like the
  rest of the menu.
- `kitchen_slips` on the PC only: id, club, bill, business day, number, kind
  (order or cancel), the items as printed, note, who sent it, when printed, when
  dismissed. Not synced. Sending is also written to the activity log, which does
  sync. Slips older than the PC's 90 days are removed with the rest.
- The two printer names, in the PC's settings.

## 9. Constraints

- The desktop toolkit loads the page as a `data:` address without encoding it,
  so the page must be URL-encoded first, or `#` and `%` cut it off.
- The toolkit's own `System::print()` hides failures, and its requests wait up
  to an hour. Printing must call the print address itself, check the answer and
  give up after 15 seconds.
- The printed page carries all its styles inside it: it can't load files.
- No printer can be tried where this is built. Tests check what is sent to the
  toolkit; paper width, cutting and text size are checked at the club.
- The website must be updated before the club PC, as the new columns travel.

## 10. Left to the builder

Layout and type sizes, how the page length is set for roll paper, and where the
buttons sit.
