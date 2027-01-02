# Setting up login codes by SMS

> **Not needed now.** Members sign in with a code the club gives them, and the site sends no SMS. This guide is kept in case texts are wanted later.

Members sign in on the website with a 6-digit code sent by SMS. Until this is set up, members can't sign in; everyone can still book with a mobile number.

It uses [Fast2SMS](https://www.fast2sms.com). In India, a business must first register itself and the exact text it sends. That is called **DLT registration**, and it can take several days, so start with it.

Menus and prices at these companies change. If a page looks different from this guide, follow the page.

## What the client needs

- The club's business papers: PAN, GST certificate, and an ID and letter for the person who signs up.
- A way to pay for the registration, if there is a fee. Reported fees go from nothing to ₹5,900 a year, depending on where you register.
- A few hundred rupees for the SMS account. One code costs about ₹0.11 to ₹0.25.

## 1. Register the business and the text (DLT)

Register on one phone company's DLT website, such as Jio, Airtel or Vi, or ask Fast2SMS to help.

1. Register the club as a business (**Principal Entity**), with its legal name.
2. Add a sender name (**Header**) of 6 letters, for example `SIXPKT`. It is what people see as the sender.
3. Add a **content template**. Choose the type for login codes: it may be called **Transactional** or **Service Implicit**. If you aren't sure which, ask the DLT website's support.
4. Paste this text exactly, on one line:

```text
{#numeric#} is your code to sign in to The Six Pocket. It works for 5 minutes. Don't share it with anyone.
```

`{#numeric#}` is where the code goes. If the page has a button to insert a number variable, use the button.

5. Wait until the business, the sender name and the text are all approved.

## 2. Open the Fast2SMS account

1. Sign up at [fast2sms.com](https://www.fast2sms.com) in the club's name, and send the papers it asks for.
2. Add at least ₹100. Its API doesn't work before the first payment.
3. In the **DLT SMS** part, add the approved business, sender name and text. Fast2SMS gives the text a **message ID**.
4. Open **Dev API** and copy the API key.

Treat the key like a password. Don't send it over chat or email, and never put it in the code.

If you turn on **API security** there, add the website server's IP address. Otherwise it refuses every code.

## 3. Fill in the website's settings

In the `.env` file on the server:

| Line | Where it comes from |
|---|---|
| `SMS_API_KEY` | The API key from **Dev API** |
| `SMS_SENDER_ID` | The approved 6-letter sender name |
| `SMS_MESSAGE_ID` | The message ID Fast2SMS gave the text |

Then run this on the server so the website reads them:

```bash
php artisan config:cache
```

## 4. Try it

Send a test to your own number, in place of the one here:

```bash
php artisan sms:test 9876543210
```

The text should arrive within a minute with the code 123456. If it doesn't go, the command says why.

Then make yourself a member at the counter and sign in at `https://www.sixpocket.in/member/login`.

Keep an eye on the balance at Fast2SMS. When it runs out, members can't sign in.
