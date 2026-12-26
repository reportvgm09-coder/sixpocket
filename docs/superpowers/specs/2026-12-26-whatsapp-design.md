# WhatsApp messages (step 7): design

Date: 2026-12-26. Status: waiting for approval.

## 1. Intent

Customers get their booking on WhatsApp and are reminded before it, so fewer
tables sit empty. A new number has to prove it is real before it can hold one.

**Decided in conversation**

- **No advance payment, and no online payment at all.** Booking stays free and
  customers pay at the club. No payment gateway is needed.
- A **WhatsApp code for new numbers only**. Regulars never see it.

**Not goals:** offers or marketing messages, bills sent automatically, reminders
about money owed, chatting with customers from the owner's panel, Hindi messages.

**What would make this a failure:** a real customer who can't book because of the
code, or a customer getting wrong, repeated or unwanted messages.

## 2. Approaches

| Way | Trade-off | |
|---|---|---|
| Meta's own WhatsApp Cloud API, called from the website | No monthly fee, only the price per message. The client sets up a Meta Business account and a number. | **Chosen [my call]** |
| An Indian WhatsApp provider in between | Help with setup and a shared inbox, for a monthly fee and usually a mark-up on each message. | Rejected; can be swapped in later behind the same code |
| Unofficial tools that drive a normal WhatsApp account | Free, but against WhatsApp's terms; the club's number can be banned. | Rejected |

## 3. The code for new numbers

A number is **known** once it has passed a code, or once a booking made with it
has been checked in at the club [my call]. A known number books as today.

For any other number, after **Confirm booking**:

1. The sheet asks for the 6-digit code just sent on WhatsApp, with the number
   shown and a **Change number** link.
2. The right code finishes the booking. The code lasts 5 minutes and allows
   5 wrong tries. **Send again** appears after 30 seconds.
3. The table isn't held meanwhile. If someone else takes it, the customer picks
   another time and isn't asked for a code again.

| Situation | What happens |
|---|---|
| The number isn't on WhatsApp, or the message can't be delivered | "We couldn't reach this number on WhatsApp. Check it, or call us to book." |
| WhatsApp itself is down, or not set up | The booking goes through, marked **number not checked** |
| Too many codes: 3 an hour to one number, 10 an hour from one connection | "Too many tries. Please wait a while or call us." |
| 200 codes in one day across the site (an attack, or a bill running up) | No more codes that day; bookings go through marked **not checked** |

The counter shows "Number not checked" on such a booking, so staff can call.
Bookings taken by phone never need a code.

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
Replying **STOP** ends all messages to that number except codes.

## 5. Owner's panel

A **Messages** page:

- switches for the code, and for each message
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
- Turning messages on affects bookings made from then on, never old ones.
- The access token and secrets live in the server's settings file (`.env`), not
  in the database, the code or the panel. Without them the site works as today.

**Data**

- `phone_checks`: number, scrambled code, tries, when sent, when passed. Cleared
  after a day.
- `messages`: booking, kind, what it told the customer (table and time), status,
  reason if it failed. Cleared after 90 days.
- `customers`: when the number was checked; when messages were stopped.
- `bookings`: number not checked; send on WhatsApp. These two travel between the
  website and the PC.
- `clubs`: the switches.

## 7. Privacy

The notice changes: the number is also used to send booking messages on
WhatsApp, which passes through Meta; how to stop them; and that codes are cleared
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

Layout of the code step, exact wording within the examples above, and the format
of the reports.
