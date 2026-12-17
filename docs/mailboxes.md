# My mailbox

[Français](mailboxes.fr.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

**Can I keep my address?** Yes, if your provider allows apps to read and send mail with the credentials described below. Start by finding your provider on this page.

Check that your plan permits IMAP and SMTP password authentication. Enable both protocols and use an app password if needed. Test the servers suggested at `/setup`.

Entries marked **to test** come from the providers' help pages but have not been confirmed with Estafette yet. If you try one, [send a report](beta.md): it will move to the [“Tested with”](tested-with.md) table.

## At a glance

| Provider | Works? | What you need |
| --- | --- | --- |
| Mailbox on your own domain (O2Switch, OVH, Ionos, Hostinger, Infomaniak, Gandi…) | Yes, tested on O2Switch and Zimbra | The mailbox password |
| Orange (orange.fr, wanadoo.fr) | To test | The password, or an app password |
| Free (free.fr) | To test | The email address's password |
| SFR (sfr.fr, neuf.fr…) | To test | The password |
| Bouygues Telecom (bbox.fr) | To test | The customer area password |
| La Poste (laposte.net) | To test | The password, IMAP turned on |
| iCloud | To test | An app-specific password |
| Yahoo, AOL | To test | An app password |
| GMX | To test | IMAP turned on in the settings |
| Gmail | To test | An app password |
| Outlook.com, Hotmail, Live | Not yet | Use the official Claude or ChatGPT connector |
| Microsoft 365 (business) | No | Official connector, enabled by your administrator |
| Proton Mail | Only on a VPS, with Proton Mail Bridge | A paid Proton plan |
| Tuta | No | Tuta offers no IMAP |
| Zoho Mail free | No | IMAP is for paid plans only |
| Fastmail | Not needed | Fastmail has its own official connector |

## Orange

- Servers: `imap.orange.fr` port 993, `smtp.orange.fr` port 465.
- The usual password still works. If you created an **app password** in the Orange customer area, use that one: once created, the old one stops working in apps.
- After a security alert, Orange sometimes turns IMAP off. “Password refused” then shows even with the right password: turn access back on from Orange's help pages.
- Orange's SMTP only sends from an Orange address, and refuses messages to more than about 80 recipients.

## Free

- Servers: `imap.free.fr` port 993, `smtp.free.fr` port 465 (or 587).
- The password is the email address's, not the subscriber account's.
- Sending from outside Free's network may require turning on “authenticated SMTP” in the subscriber console (a recent option, to be confirmed).
- A mailbox left unused for a long time may be disabled.

## SFR

- Servers: `imap.sfr.fr` port 993, `smtp.sfr.fr` port 465.
- 06/07…@sfr.fr addresses disappear when the subscription ends. A mailbox not used for 12 months is deleted.

## Bouygues Telecom

- Servers: `imap.bbox.fr` port 993, `smtp.bbox.fr` port 465.
- The password is the customer area's.

## La Poste

- Servers: `imap.laposte.net` port 993, `smtp.laposte.net` port 465.
- IMAP access may have to be turned on in the laposte.net mailbox settings.

## iCloud

- Servers: `imap.mail.me.com` port 993, `smtp.mail.me.com` port 587.
- **App-specific password required**: appleid.apple.com, Sign-In and Security, App-Specific Passwords.
- If the full address is refused as the IMAP user name, open “Server settings” and enter only the part before the @.

## Yahoo and AOL

- Servers: `imap.mail.yahoo.com` / `smtp.mail.yahoo.com`, `imap.aol.com` / `smtp.aol.com`, ports 993 and 465.
- **App password required**: Account settings, Security, Generate app password.

## GMX

- Servers: `imap.gmx.fr` and `mail.gmx.fr` (`.com` or `.net` depending on your address), ports 993 and 465.
- IMAP is **off by default**: Settings, POP3 & IMAP. GMX turns it off again after a long time without use.

## Gmail

- Servers: `imap.gmail.com` port 993, `smtp.gmail.com` port 465.
- You need 2-Step Verification and then an **app password** (myaccount.google.com, Security). Google discourages this method, but it still works.
- Claude, ChatGPT and Le Chat have an official Gmail connector. Estafette is still useful for the HTML signature, guaranteed draft mode, new email alerts and other agents.

## Outlook.com, Hotmail and Microsoft 365

Since September 2024, Microsoft refuses passwords for IMAP on Outlook.com and Hotmail. This needs a “Sign in with Microsoft” connection, planned for a later version. Meanwhile, use Claude's Microsoft 365 connector (personal accounts accepted) or ChatGPT's Outlook app.

## Proton Mail

Proton encrypts email and opens only through **Proton Mail Bridge**, for paid plans only. Bridge must run on the same machine as Estafette: possible on a VPS (`--cli` mode), impossible on shared hosting. Bridge uses a self-signed certificate, which `/setup` refuses today: this path is still **to test**.

## When it does not work

- **“Your hosting blocks connections to mail servers”**: the problem is Estafette's hosting, not the mailbox. Some free or shared hosts close port 993. See [Hosting Estafette for free](free-hosting.md).
- **“Your mailbox's server does not answer”**: the server name or port is wrong.
- **“Your mailbox refused this password”**: the password is wrong, or the provider needs an app password.
