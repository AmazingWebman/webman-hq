# Webman HQ

Client portal for The Amazing Webman, built as a WordPress plugin.

**Phase 1 (version 0.4.0):** clients log in with an emailed link (no password needed), ask for work, attach files, follow each request's status, reply to messages, approve quotes and sign off finished work. On your side there's an Inbox, a request view (with replies, private notes, status changes and quotes), Clients and Settings in the WordPress dashboard.

On laptops and desktops the portal switches to a black sidebar layout that matches theamazingwebman.com.

Coming next: Payments (Stripe), Projects and Send content (Webflow), WhatsApp.

---

## Install on SiteGround (hq.theamazingwebman.com)

Webman HQ runs on its own WordPress install, so the portal is the whole site and nothing on your main website can break it.

1. **Create the subdomain.** SiteGround Site Tools → Domain → Subdomains → create `hq.theamazingwebman.com`.
2. **Install WordPress on it.** Site Tools → WordPress → Install & Manage → choose the `hq` subdomain. Use a strong admin password.
3. **Turn on HTTPS.** Site Tools → Security → SSL Manager → install a free Let's Encrypt certificate for the subdomain, then Security → HTTPS Enforce → on.
4. **Hide it from Google.** In WordPress: Settings → Reading → tick *Discourage search engines from indexing this site*. (The portal also sends `noindex` on every page.)
5. **Permalinks.** Settings → Permalinks → choose *Post name* → Save.
6. **Install the plugin.** Download the repo as a zip (GitHub → Code → Download ZIP), then Plugins → Add New → Upload Plugin → choose the zip → Install → Activate.
7. **Settings.** Webman HQ → Settings:
   - *Emails come from (address)*: an address on your own domain, e.g. `hq@theamazingwebman.com` (create it in Site Tools → Email → Accounts). This keeps login emails out of spam.
   - *Send new requests and replies to*: where you want to be notified.
   - Press **Send test email** and check it arrives.
8. **Add your first client.** Webman HQ → Clients → *Add a client*. Tick *Email them a login link now*.
9. **Security for your admin login.** Install the *SiteGround Security* plugin and turn on two-factor authentication for admin users.

Clients log in at `https://hq.theamazingwebman.com/login/`.

### Email delivery

Login links are emailed, so reliable email matters. SiteGround's own mail usually works when the From address is on your domain. If emails land in spam, add an SMTP plugin (e.g. WP Mail SMTP) using your SiteGround mailbox, and check SPF/DKIM are on in Site Tools → Email → Authentication.

### Updating

Download the new zip from GitHub, then Plugins → Add New → Upload Plugin → choose the zip → *Replace current with uploaded*. Your data is kept.

---

## How it works

| Area | Details |
| --- | --- |
| Login | One-time link by email, valid 15 minutes (welcome links 7 days). Opening the link shows a **Log me in** button, so email scanners that open links can't use them up. Clients stay logged in for 30 days. Optional password, set in My account. |
| Statuses | Received, Waiting on you, In progress, Ready to check, Done. Colour plus words. |
| Quotes | Sending a quote sets *Waiting on you*; the client taps **Approve** and it moves to *In progress*. |
| Sign-off | Set *Ready to check*; the client taps **Looks good** (Done) or replies, which moves it back to *In progress*. |
| Files | Pictures, videos (MP4, MOV, WebM), audio (MP3, M4A), PDFs, Office files, text, CSV and zip; up to 100 MB each by default, capped by the server's PHP upload limit. Videos play in the browser (with byte-range streaming for iPhones). Stored in `wp-content/uploads/webman-hq-private/` with web access blocked. Only the client who owns a file (or you) can open it. |
| Emails | Clients can choose every update or only when something needs them. You're emailed about new requests (marked [URGENT] when urgent), replies, quote approvals and sign-offs. |
| Several websites | Add each of a client's websites on their Clients page. Clients pick the website when they ask for something, and can filter Requests by website. You can pick the website when adding a request for them, and the Inbox shows it. |
| Big files | Clients (and you) can paste Google Drive, Dropbox, OneDrive or WeTransfer links instead of uploading. Links show as labelled chips; your email flags WeTransfer links because they expire after a few days. |
| Private notes | Tick *Private note* when replying; clients never see these. |

## Security notes

- Client accounts use the `hq_client` role and are kept out of `/wp-admin`.
- Every form has a WordPress nonce; every request, file and message is checked against the logged-in client's business.
- Login links are stored hashed, single-use and rate-limited (5 per email and 20 per IP per hour). The password form only accepts client accounts and is rate-limited.
- The login form behaves the same whether or not an email is registered.

## Development

Plain PHP 8 and WordPress 6.4+, no build step. Fonts (Inter, Space Grotesk, JetBrains Mono) are bundled under the SIL Open Font License, so nothing loads from Google.

```
webman-hq.php            Plugin bootstrap
includes/                Settings, install, data, auth, files, emails, requests, portal routes, admin
templates/               Portal pages and the email layout
assets/                  Portal and admin CSS, small JS, fonts
```

## Email replies (0.4.0)

Clients can reply to any HQ email, or email a new request, without logging in. You can reply to HQ's emails to answer a client.

1. In SiteGround, create a mailbox for HQ (Site Tools → Email → Accounts), e.g. hq@theamazingwebman.com.
2. In WordPress: Webman HQ → Settings → Email replies. Enter the address, IMAP server, username and password, tick "Turn on", save.
3. Optional but recommended: a SiteGround cron job every 2 minutes running `php /path/to/wp-cron.php` (the exact command is shown on the settings page).

How emails are matched: HQ's emails carry a reference like [HQ-42] in the subject and thread headers. A reply from one of the client's contacts is added to that request; a new email from a contact starts a new request; an email from you is sent to the client as your reply. Replies you send from the HQ mailbox itself (webmail or phone) are picked up from its Sent folder and logged on the request. Anything else (unknown senders) is forwarded to you; auto-replies and bounces are ignored. Quoted history and signatures are removed; attachments are checked like uploads; Google Drive/WeTransfer/Dropbox links become link chips. Only emails that arrive after you turn it on are read.

## Keeping clients apart (0.4.2)

- Portal: every request, message and file is checked against the logged-in client. Private notes and internal files are never shown to clients.
- Outgoing emails only ever go to the contacts of the request's own client, looked up in HQ, never to an address taken from an incoming email.
- An email only joins a request if the sender is a contact of that request's client. Otherwise it becomes a new request in the sender's own account (or is forwarded to you if HQ doesn't know them).
- Your replies by email are only sent on to a client if they're a reply to HQ's notification email to you (proved by a secret code in the hidden thread headers). An email that just uses your address is saved as a private note and you're told.
- Emails their provider marks as faked (DMARC/SPF fail) are not added; you're told.
- Emails you send from the HQ mailbox are only shown to the client if they were sent to that client's contacts and no other client. Otherwise they're kept as a private note.
- The admin reply box shows exactly who the reply will be emailed to.

## Pages to check (0.5.0)

When you set a request to "Ready to check", paste one link or a whole list in "Pages to check" (headings like "Blogs" on their own line group the pages; "Title - URL" sets a title, otherwise it's made from the link). The client gets the list by email and signs off each page in HQ: "Looks good" or "Needs changes" with a note. When they tap Send (nothing is sent before that): all good closes the request; any changes come to you in one message and the request goes back to In progress. Clients can also "Send my notes so far" or mark the rest as good. Send Ready again after fixing: approved pages stay approved.

## Voice notes (0.7.0)

Clients can record a voice note instead of typing, on "Ask for something" and in the reply box (up to 5 minutes; listen back, record again or delete before sending). It's sent as an audio file and plays in the client's portal and in your request view. Works in current Chrome, Safari (iPhone/Mac), Edge and Firefox on https; where a browser can't record, the button simply doesn't show.

## Voice note transcripts (0.8.0)

Settings → Voice note transcripts: choose ElevenLabs (Scribe) or OpenAI and add an API key (stored encrypted; "Save and test" checks it with a second of silence). Every audio file, whether recorded in HQ or attached to an email, is then transcribed straight away. The text is saved with the recording, shown under the player (clients: "Show what was said"; you: always shown), and included in HQ's emails to you. A voice-only request uses what was said as its text and title. If the service is down, HQ retries automatically (2, 10 and 20 minutes later) and you can press "Transcribe now".
