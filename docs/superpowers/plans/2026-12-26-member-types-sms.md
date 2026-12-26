# Member types and SMS login: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Guests, members and exclusive members are told apart everywhere, only members can have credit, and members sign in with an SMS code.

**Architecture:** The type is one column on `memberships`, changed only on the website and sent down to the club PC. Login codes go through a new `App\Sms\Sms` port with a Fast2SMS adapter; WhatsApp keeps only booking messages.

**Tech stack:** Laravel 13, Livewire 4, Filament 5, Pest 4, Laravel's HTTP client.

**Spec:** `docs/superpowers/specs/2026-12-26-member-types-sms-design.md`

## Global constraints

- Types: `member` (label **Member**) and `exclusive` (label **Exclusive**). A new membership is always `member`.
- Only the owner changes the type. The type changes no price or rule.
- Only members can have credit. The refusal is "Make them a member first."
- Code: 6 digits, 5 minutes, 5 tries, 30 seconds between codes, 3 an hour to a number, 10 an hour from a connection, 200 a day. Signed in for 90 days. These already work: don't change them.
- SMS text: "123456 is your code to sign in to The Six Pocket. It works for 5 minutes. Don't share it with anyone."
- An SMS is never sent twice by the site itself.
- No key, code or number in logs, errors or the repository.
- Existing members become `member`. Deploy the website before the PC app.

## What Fast2SMS expects

Its documentation can't be opened from the build machine. This comes from search summaries of it, so the first real SMS is the check.

- `POST https://www.fast2sms.com/dev/bulkV2`, JSON, with the key alone in the `authorization` header.
- Body: `route` = `dlt`, `sender_id`, `message` = the approved text's message ID, `variables_values` = the code, `numbers` = 10 digits, `flash` = 0.
- Refused when the HTTP status is an error, or the body has `return: false` or a `status_code` of 400 or more. The code is in `status_code`.
- Codes: 411 bad number and 427 opted out are about one number. 412 and 413 key, 414 server address not allowed, 416 no balance, 406, 424 and 425 sender or text, 996 papers not checked, 999 no first top-up: these affect everyone.

## Review focus

1. A club PC with an older copy of a membership sends it up: the website's type stays. (Task 1)
2. A guest approved for credit before this change tries to use it: refused, also for the owner's override. (Task 2)
3. A membership ends and is given again: the old credit approval doesn't come back by itself. (Task 2)
4. Fast2SMS answers 200 but says the SMS was refused: treated as a failure. (Task 3)
5. SMS works while WhatsApp isn't set up, and the other way round. (Task 4)

---

### Task 1: Member and Exclusive

**Files:**
- Create: `database/migrations/2026_12_27_000005_add_type_to_memberships.php`, `app/Members/SetMemberType.php`, `resources/views/components/member-tag.blade.php`
- Modify: `app/Models/{Membership,Customer,Activity}.php`, `app/Hub/ApplyPush.php`, `app/Counter/CounterBoard.php`, `app/Livewire/Counter.php`, the six counter views with `tag-member`, `resources/css/counter.css`, `CustomerResource`, `ViewCustomer` and its view, `site/member/account.blade.php`, `resources/css/site.css`
- Test: `tests/Feature/Members/MemberTypeTest.php`, `tests/Feature/Hub/MembershipSyncTest.php`

**Interfaces:**
- `memberships.type` string(10), default `member`. `Membership::MEMBER`, `Membership::EXCLUSIVE`, `Membership::TYPES` (value to label), `label(): string`.
- `Customer::memberLabel(?int $clubId = null): ?string`: `Member`, `Exclusive`, or null for a guest. `isMember()` stays.
- `SetMemberType::handle(Club, Customer, User $by, string $type): void`. Refuses with `CounterException` on the PC, for anyone but the owner, for a guest, or for an unknown type. Records `member.type` when it changes.
- The `member` value in the counter's data becomes the label or null. `<x-member-tag :label>` draws it, and nothing for null.

- [ ] **Step 1: Write the failing tests**
  - a new member is `member`; the owner makes them exclusive and back, once in the activity log each time
  - staff, the PC, a guest and an unknown type are refused, and nothing changes
  - they stay signed in, and their balance is the same
  - ended and given again: `member`
  - the counter's card, booking list, booking, customer list and customer show **Exclusive**, and never both badges
  - owner's list shows the type, with filters Members (both types) and Exclusive; My account shows the badge
  - the type reaches the PC by sync and by full refresh; a membership pushed from the PC as `exclusive` is stored as `member`; an older copy pushed up doesn't change the website's
- [ ] **Step 2:** Run them. Expected: FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run them, then the whole suite. Expected: PASS.
- [ ] **Step 5:** Commit "Members: member and exclusive".

### Task 2: Credit for members only

**Files:**
- Modify: `app/Counter/PayBill.php`, `app/Members/EndMembership.php`, `ViewCustomer` and its view, `app/Livewire/Counter.php`, `customer-sheet.blade.php`, `database/seeders/DemoSeeder.php`
- Test: `tests/Feature/Credit/MembersOnlyTest.php`; adjust the existing credit tests so their customers are members

**Interfaces:**
- `PayBill` throws a plain `CounterException('Make them a member first.')` for a guest before looking at the account, so the owner's override isn't offered.
- `EndMembership::end()` also sets `active = false` on their credit account at that club.
- **Credit limit** in the owner pages is disabled for a guest, and the card says "Make them a member to give credit."

- [ ] **Step 1: Write the failing tests**
  - a guest with an approved account is refused, with and without the owner's override; the bill stays open
  - both types can use credit up to their limit
  - ending a membership stops credit; what they owe stays; staff can take a repayment; given again, credit is off until the owner approves it
  - the owner's page disables the limit for a guest
- [ ] **Steps 2-4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "Credit: members only".

### Task 3: Sending an SMS

**Files:**
- Create: `app/Sms/{Sms,Fast2Sms,SmsFailed}.php`, `app/Console/Commands/SmsTestCommand.php`, `tests/Support/FakeSms.php`
- Modify: `config/services.php`, `.env.example`, `config/nativephp.php` (`SMS_*` never goes into the installer), `AppServiceProvider`, `tests/Pest.php` (`fakeSms()`)
- Test: `tests/Feature/Sms/Fast2SmsTest.php`

**Interfaces:**
- `Sms::ready(): bool` (website only, all of `SMS_API_KEY`, `SMS_SENDER_ID`, `SMS_MESSAGE_ID` filled); `Sms::sendCode(string $phone, string $code): void`, throws `SmsFailed(string $reason, bool $everyone)`.
- Connect 3 s, whole request 8 s, no redirects, no retries.
- `php artisan sms:test {number}` sends the code 123456 and prints the result in plain words. The setup guide uses it.
- `FakeSms`: `ready`, `fails`, `sent[]` (phone, code), `lastCode()`.

- [ ] **Step 1: Write the failing tests** for the exact request; 200 with `return: false`; each code group above; no answer; ready only with every setting and never on the PC; no key, code or number in any reason; the command's success, failure and wrong number.
- [ ] **Steps 2-4:** FAIL, implement, PASS.
- [ ] **Step 5:** Commit "SMS: sending through Fast2SMS".

### Task 4: Members sign in by SMS

**Files:**
- Move: `app/WhatsApp/Outage.php` to `app/Members/CodesDown.php`
- Modify: `app/Members/SendLoginCode.php`, `site/member/{login,account}.blade.php`, `customer-sheet.blade.php`, `app/WhatsApp/Template.php` (drop `loginCode`), Messages page wording, `config/sixpocket.php` comments
- Test: `tests/Feature/Members/{MemberLoginTest,AccountPageTest}.php`, WhatsApp tests that used the login code

- [ ] **Step 1: Change the tests first**
  - every existing login test now reads the code from `fakeSms()`, with no WhatsApp message sent
  - login works with WhatsApp not set up; booking messages work with SMS not set up
  - someone who replied STOP on WhatsApp still gets their SMS code
  - the page says "We'll send a 6-digit code by SMS."
  - My account shows "You owe ₹0" with "Nothing to pay" at zero, the amount when they owe, and "The club owes you" when it does
- [ ] **Steps 2-4:** FAIL, implement, PASS; whole suite.
- [ ] **Step 5:** Commit "Members: sign in with an SMS code".

### Task 5: Privacy, guides and browser check

**Files:**
- Create: `docs/sms-setup.md`
- Modify: `site/privacy.blade.php`, `docs/whatsapp-setup.md` (four texts, no login), `README.md`, `tests/Browser/{member,credit}-flow.mjs`, `docs/superpowers/specs/2026-12-26-whatsapp-design.md` (a line pointing to the new design)
- Test: `tests/Feature/Site/PrivacyPageTest.php`, the guide test in `PruneMessagesTest.php`

- [ ] **Step 1: Write the failing tests** — privacy says codes go by SMS through a provider, and WhatsApp only carries booking messages; the SMS guide has the exact text with `{#numeric#}`.
- [ ] **Steps 2-4:** FAIL, implement, PASS.
- [ ] **Step 5: Write `docs/sms-setup.md`** — DLT registration, sender name, the text with `{#numeric#}` in place of the code, the Fast2SMS account (papers, first ₹100 top-up, server address if API security is on), the three `.env` lines, `sms:test`.
- [ ] **Step 6: Browser check** at 360 px with stand-ins for SMS and WhatsApp: guest books; staff add them; the owner makes them exclusive and gives credit; they sign in by SMS and see the badge and balance; no console errors; nothing wider than the screen. Run the other browser checks beside it.
- [ ] **Step 7:** Whole suite on SQLite and MariaDB; commit "Member types and SMS login: privacy, guides and browser check"; push; confirm the Windows build.
