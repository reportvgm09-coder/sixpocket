# Guests, members and exclusive members, with SMS login: design

Status: approved. Credit made simpler at the client's request (section 4). It changes parts of
`2026-12-26-whatsapp-design.md` (login codes) and
`2026-12-24-customers-credit-design.md` (who can have credit). Where they
differ, this one counts. "[my call]" marks a decision the client hasn't made.

## 1. Why

The client wants one clear map of who a customer is and what they can do, and
login codes by SMS, which reach every phone.

## 2. The map

| | Guest | Member | Exclusive member |
|---|---|---|---|
| Becomes one | By booking | Staff or the owner add them | The owner chooses it |
| Login | None | Number, then SMS code | Same |
| Book tables and PS5 | Yes, with a number | Yes, nothing to type | Same |
| Balance (what they owe) and past bills | No | Yes | Same |
| Credit | No [my call] | If the owner switches it on | Same |
| Other benefits | - | - | Later |

**Not in this change:** the exclusive benefits. The client will name them later.
For now the type is stored and shown, and changes no price or rule.

## 3. Member types

- A new member starts as **Member**. Only the owner can switch someone between
  Member and Exclusive, on the customer's page in the owner pages [my call].
  Benefits may cost the club money, so staff can't hand it out.
- An **Exclusive** badge shows in place of the Member badge: on the counter, in
  the owner's customer list (with a filter) and on My account.
- Switching doesn't sign anyone out or touch what they owe. It is in the
  activity log.
- If a membership ends and is given again, it starts as Member.
- The club PC shows the type and can't change it.

## 4. Credit

The client asked for a less complicated credit system. It is now:

- **One switch per member**, "Can play on credit", next to their type. It is off
  until the owner turns it on, and works the same for both types.
- **One limit for the whole club** [my call], in Booking rules: the most a member
  can owe. It starts at ₹2,000.
- **No exceptions at the counter** [my call]. "Allow anyway" is gone; the owner
  raises the limit instead.
- **On credit** shows on a bill only when the customer is a member with credit
  on. Otherwise staff don't see it.
- **Only members can have credit** [my call], so someone who owes money can
  always sign in and see it.
- Ending a membership ends credit. What they owe stays on their account until it
  is paid, and staff can still take the payment. Given again, credit starts off.

Taking repayments, writing off a debt and the records of both stay as they are.

## 5. Login by SMS

- The code goes by SMS only. Everything else stays: 6 digits, 5 minutes, 5
  tries, a new code after 30 seconds, the hourly and daily limits, and staying
  signed in for 90 days.
- Text: "123456 is your code to sign in to The Six Pocket. It works for 5
  minutes. Don't share it with anyone." The final wording has to match what is
  registered, letter for letter.
- Login no longer needs WhatsApp. If SMS isn't set up or is down, the page says
  "We can't send codes right now. You can still book with your number."
- An SMS is sent once. If the answer doesn't come, it isn't repeated: the member
  can press **Send a new code**.

**My account** always shows the balance at the top, also when it is ₹0.

**WhatsApp** keeps its booking messages as an optional extra, off until the owner
turns them on. Its login code text is removed from the code and the guide.

## 6. Approaches

| Way | Trade-off | |
|---|---|---|
| **Fast2SMS**, on the registered (DLT) route | Published prices and documented errors; the client registers with DLT first | **Chosen [my call]** |
| MSG91 | Also well known, but I found no published price | |
| A service that says it needs no registration | Faster to start, but I couldn't confirm it follows the rules | |

Sending sits behind one small piece of code, so changing provider later touches
only that. The key lives in the server's `.env`, never in the code or database.

## 7. Data

- `memberships`: the type, `member` or `exclusive`, and credit on or off. Both
  travel to the club PC, which can't change them.
- `clubs`: the credit limit.
- The separate table of credit accounts goes. Members who were approved keep
  credit; anyone approved who isn't a member has to become one.
- Everyone who is a member now becomes Member.

The privacy notice changes: login codes go by SMS through the provider, not by
WhatsApp.

## 8. What the client sets up

1. DLT registration for the business, the 6-letter sender name and the text
   above. It needs the business papers and can take several days. Reported cost
   is from nothing to ₹5,900 a year, depending on where they register.
2. A Fast2SMS account with some balance. One code costs about ₹0.11 to ₹0.25.

A setup guide with the exact text comes with the build. Until it's done,
members can't sign in; booking works as usual.

## 9. Left to the builder

The look of the badge, and exact wording within the examples above.
