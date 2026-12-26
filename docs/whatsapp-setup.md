# Setting up WhatsApp

This turns on two things on the website: booking messages, and login codes for members. Until it's done, nothing is sent and booking works as usual.

The website must be live at `https://www.sixpocket.in` before step 5.

Meta moves its menus around, so a button may have a slightly different name from the one here. Meta's own guide is [WhatsApp Cloud API: Get started](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started).

## What the client needs

- A **Meta Business account** in the club's legal name, verified with its business papers. It can start before it's verified, with a lower daily limit.
- A **phone number used only for these messages**. It must be able to get an SMS or a call once. Don't use the club's current WhatsApp number: that one should stay in the WhatsApp app.
- A **payment card** on the WhatsApp account. Meta charges for each message.

## 1. Make the app

1. Go to [developers.facebook.com](https://developers.facebook.com), sign in and create an app with the **WhatsApp** use case. Connect it to the club's business account.
2. Under **WhatsApp**, **API Setup**, add the phone number. The display name is **The Six Pocket**. Confirm the number with the code Meta sends.
3. If the number shows as not registered, register it. Meta asks for a 6-digit PIN of your choice: keep it safe.
4. Add the payment card to the WhatsApp account.

## 2. Make a lasting token

The token on the API Setup page stops working after a day. For one that lasts:

1. In the business settings, open **System users** and add one.
2. Give it the app and the WhatsApp account, with full control.
3. Generate a token for the app that never expires, with the permissions `whatsapp_business_messaging` and `whatsapp_business_management`.

Treat the token like a password. Don't send it over chat or email, and never put it in the code.

## 3. Add the message texts

In **WhatsApp Manager**, **Message templates**, create these five. The language is **English** (`en`), not English (US) or (UK). The names, and the numbers in `{{ }}`, must be exactly as they are here. The sample values are what Meta asks for as examples.

Meta checks each one, which can take from minutes to a day or more.

### `login_code`

Category: **Authentication**. Meta writes the text itself.

- Code delivery: **Copy code**
- Add the security recommendation: yes
- Expiry time: 5 minutes

### `booking_confirmed`

Category: **Utility**

**Header (text)**

```text
Booking confirmed · {{1}}
```

Sample: `SP-7K2M`

**Body**

```text
Hi {{1}}, {{2}} is yours on {{3}}. {{4}}, pay at the club. We hold the table for {{5}} minutes after the start time.
```

Samples: `Ravi`, `Snooker 1`, `Sat 26 Dec, 7:00 to 8:00 PM`, `₹360`, `15`

**Footer:** `Reply STOP to end booking messages`

**Button: Visit website, dynamic URL, labelled "View or cancel"**

```text
https://www.sixpocket.in/b/{{1}}
```

Sample: `https://www.sixpocket.in/b/SP-7K2M?k=sample`

### `booking_reminder`

Category: **Utility**

**Header (text)**

```text
See you at {{1}}
```

Sample: `7:00 PM`

**Body**

```text
Hi {{1}}, a reminder that {{2}} is booked for you on {{3}}. Can't make it? Please cancel so someone else can play.
```

Samples: `Ravi`, `Snooker 1`, `Sat 26 Dec, 7:00 to 8:00 PM`

**Footer:** `Reply STOP to end booking messages`

**Button: Visit website, dynamic URL, labelled "View or cancel"**

```text
https://www.sixpocket.in/b/{{1}}
```

Sample: `https://www.sixpocket.in/b/SP-7K2M?k=sample`

### `booking_changed`

Category: **Utility**

**Header (text)**

```text
Booking changed · {{1}}
```

Sample: `SP-7K2M`

**Body**

```text
Hi {{1}}, your booking has changed. It is now {{2}} on {{3}}. If that doesn't suit you, cancel below or call the club.
```

Samples: `Ravi`, `Snooker 2`, `Sat 26 Dec, 7:30 to 8:30 PM`

**Footer:** `Reply STOP to end booking messages`

**Button: Visit website, dynamic URL, labelled "View or cancel"**

```text
https://www.sixpocket.in/b/{{1}}
```

Sample: `https://www.sixpocket.in/b/SP-7K2M?k=sample`

### `booking_cancelled`

Category: **Utility**

Put the club's real phone number in place of CLUB NUMBER before sending it for approval.

**Header (text)**

```text
Booking cancelled · {{1}}
```

Sample: `SP-7K2M`

**Body**

```text
Hi {{1}}, the club has cancelled your booking for {{2}} on {{3}}. Please call us on CLUB NUMBER to find another time.
```

Samples: `Ravi`, `Snooker 1`, `Sat 26 Dec, 7:00 to 8:00 PM`

**Footer:** `Reply STOP to end booking messages`

No button.

## 4. Fill in the website's settings

In the `.env` file on the server:

| Line | Where it comes from |
|---|---|
| `WHATSAPP_TOKEN` | The token from step 2 |
| `WHATSAPP_PHONE_ID` | **Phone number ID** on the API Setup page. It isn't the phone number itself. |
| `WHATSAPP_APP_SECRET` | The app's settings, **Basic**, **App secret** |
| `WHATSAPP_VERIFY_TOKEN` | Any long random text you make up. You type it again in step 5. |

Then run this on the server so the website reads them:

```bash
php artisan config:cache
```

## 5. Let WhatsApp report back

This is how the website learns that a message arrived, and hears STOP.

1. In the app, open **WhatsApp**, **Configuration**, and edit the webhook.
2. Callback URL: `https://www.sixpocket.in/api/whatsapp`
3. Verify token: the same text as `WHATSAPP_VERIFY_TOKEN`.
4. Press **Verify and save**, then subscribe to the **messages** field.
5. Switch the app to **Live** if Meta shows it as in development.

## 6. Try it

1. Sign in as the owner and open **Messages** in the owner pages.
2. Press **Send a test message** and type your own number. It should arrive in seconds.
3. Reply `STOP` to it. You should get "You won't get booking messages any more." Then reply `START`.
4. Turn on the messages you want and press **Save**. They cover bookings made from then on.
5. Make a booking on the website with your own number. In **Bookings**, open it: the message should say **Delivered** or **Read**. If it stays on **Sent**, check step 5.
6. Make yourself a member at the counter, then sign in at `https://www.sixpocket.in/member/login`.

If a message doesn't go, **Messages** says why under **Didn't go**.
