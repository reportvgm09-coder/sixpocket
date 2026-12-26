# WhatsApp messages and member login (step 7): design

> Changed later: login codes go by SMS, and members have a type. See `2026-12-26-member-types-sms-design.md`.

Date: 2026-12-26. Status: approved.

## 1. Intent

Customers get their booking on WhatsApp and are reminded before it, so fewer
tables sit empty. The club's regulars become members, who sign in and book
without typing their details.

**Decided in conversation**

- **No advance payment, and no online payment at all.** Booking stays free and
  customers pay at the club. No payment gateway is needed.
- **Guests book with only a mobile number.** No code, no password.
- **Members sign in with a WhatsApp code.** The club adds them; nobody can sign
  up on the website.

**Not goals:** offers or marketing messages, bills sent automatically, reminders
about money owed, chatting with customers from the owner's panel, Hindi messages,
membership fees, member prices, loyalty points.

**What would make this a failure:** a guest seeing anything about a member by
typing their number, or a customer getting wrong, repeated or unwanted messages.

## 2. Approaches

| Way | Trade-off | |
|---|---|---|
| Meta's own WhatsApp Cloud API, called from the website | No monthly fee, only the price per message. The client sets up a Meta Business account and a number. | **Chosen [my call]** |
| An Indian WhatsApp provider in between | Help with setup and a shared inbox, for a monthly fee and usually a mark-up on each message. | Rejected; can be swapped in later behind the same code |
| Unofficial tools that drive a normal WhatsApp account | Free, but against WhatsApp's terms; the club's number can be banned. | Rejected |

## 3. Guests and members

### Guests

- The booking form asks for a mobile number. The name is optional: "so we can
  call you by name".
- Nothing stops a made-up number, as today. The limit of 2 upcoming bookings per
  number, the 15-minute no-show limit and the no-show count stay.
- **A member's number typed by a guest** books normally, and the page shows
  nothing about that member: not their name, not that they are a member. It
  doesn't change the member's stored name either. The member gets the booking
  message, so they can cancel it if it wasn't them.

### Becoming a member

- On the counter, staff or the owner open a customer and press **Make member**.
  It needs a name and a mobile number. It works without internet; the member can
  sign in once the PC is back in touch with the website.
- The owner can do the same in the panel, and can **End membership**. Staff can
  add but not end one [my call]. Both are in the activity log.
- Members are marked on the counter, wherever their name shows.
- Membership belongs to one club, ready for the second one.

### Signing in

1. **Member login** on the site asks for the mobile number.
2. A 6-digit code arrives on WhatsApp. It lasts 5 minutes and allows 5 wrong
   tries. **Send again** appears after 30 seconds.
3. The phone stays signed in for 90 days [my call], until **Sign out**.

| Situation | What happens |
|---|---|
| The number isn't a member's | The same screen as for a member: "If this number is a member's, a code is on its way. Not a member? Ask at the counter, or book with just your number." No code is sent. |
| WhatsApp is down, or not set up | "We can't send codes right now. You can still book with your number." |
| Too many codes: 3 an hour to one number, 10 an hour from one connection, 200 a day across the site | "Too many tries. Please wait a while, or book with your number." |
| Membership ended, or the number changed or deleted | Signed out everywhere at once |

### What a member gets

- **Booking:** pick a time and confirm; name and number are already there.
- **My account:**
  - upcoming bookings, with cancel
  - past visits, each with its bill
  - what they owe, if they play on credit. It is only shown; they pay at the club.

## 4. The messages

All in English, and only about the customer's own booking.

| Message | When |
|---|---|
| **Booked** | As soon as the booking is made, online or by phone |
| **Reminder** | 2 hours before the start; skipped if booked less than 3 hours ahead |
| **Changed** | Staff moved it to another table or time |
| **Cancelled** | Staff cancelled it, with the club's number |

Example:

> **Booking confirmed · SP-7K2M**
> Hi Ravi, Snooker 1 is yours on Sat 26 Dec, 7:00 to 8:00 PM. ₹360, pay at the
> club. We hold the table for 15 minutes.
> [View or cancel]

- **View or cancel** opens the booking's page, which already exists.
- No message about a booking whose start has passed, one already checked in, or
  one the customer cancelled themselves.
- Several quick changes give one message with the latest details.
- Each message is sent once. A temporary failure is tried again for up to
  15 minutes.
- Bookings the club PC took offline get their message when they reach the
  website.

**Asking first:** the booking form says "We'll send your booking details on
WhatsApp." On the counter's phone booking form, **Send on WhatsApp** is on, and
staff turn it off if the customer doesn't want it.

**Replies:** nobody reads this number. A reply gets one automatic answer a day:
"This number only sends booking messages. Please call or WhatsApp us on …".
Replying **STOP** ends all messages to that number except login codes. **START** brings
them back [my call].

## 5. Owner's panel

A **Messages** page:

- a switch for each message
- **Send a test message** to a number the owner types
- this month's count of messages, by kind
- the last failures, with the reason in plain words

A booking's own page in the panel shows which messages it got and whether they
arrived.

## 6. How it works

- Everything is sent by the website. The club PC sends nothing.
- Every minute the website compares each upcoming booking with what its customer
  was last told, and sends what is missing. So it makes no difference whether a
  change came from the site, the counter or the PC's sync. An online booking's
  first message goes at once instead of waiting for the minute.
- WhatsApp reports deliveries and replies to an address on the website. Each
  report's signature is checked before it is believed.
- Without messages set up, member login can't work, and the site says so.
- Turning messages on affects bookings made from then on, never old ones.
- The access token and secrets live in the server's settings file (`.env`), not
  in the database, the code or the panel. Without them the site works as today.

**Data**

- `login_codes`: number, scrambled code, tries, when sent. Cleared after a day.
- `memberships`: club, customer, who added them and when, when it ended. Travels
  between the website and the PC.
- Member sign-ins are kept apart from staff logins: a member can never reach the
  counter or the owner's panel.
- `messages`: booking, kind, what it told the customer (table and time), status,
  reason if it failed. Cleared after 90 days.
- `customers`: when messages were stopped.
- `bookings`: the name the guest typed, if any; send on WhatsApp. Both travel
  between the website and the PC.
- `clubs`: the switches.

## 7. Privacy

The notice changes: the number is also used to send booking messages on
WhatsApp, which passes through Meta; how to stop them; what a member's account
shows, and the cookie that keeps them signed in; and that codes are cleared
after a day and message records after 90 days. "We never share your details" must
be reworded, because Meta delivers the messages.

## 8. What the client sets up

1. A Meta Business account, with the business verified. An unverified one is
   reported to be limited to about 250 customers a day, which is enough to start.
2. A phone number used only for these messages. The club's current WhatsApp
   stays as it is.
3. The five message texts, submitted to Meta for approval. The exact texts come
   with the build.
4. A payment card on the Meta account. Booking messages and codes are reported
   at about ₹0.115 each plus GST; 1,000 bookings a month with a reminder each is
   roughly ₹270.

## 9. Constraints

- Nothing can be sent for real until 1 to 4 are done. Until then, tests use a
  stand-in that answers as Meta's documentation says.
- Deliveries and replies need the website live on its domain with HTTPS (step 8).

## 10. Left to the builder

Layout of the login and account pages, exact wording within the examples above, and the format
of the reports.
