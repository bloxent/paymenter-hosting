# Hosting for Paymenter

Websites, mail, clouds, S3 storage, VPN, voice and media from one extension, and your customers manage all of it in the shop. Part of Bloxent, by Zrzur.

<!-- cover -->
![Hosting for Paymenter: thirteen kinds of hosting, one page](art/cover.png)
<!-- /cover -->

## The systems

| What you sell | Systems |
|---|---|
| Websites | cPanel, HestiaCP, CloudPanel, CyberPanel, Froxlor |
| Mail for a domain | mailcow |
| Files and storage | Nextcloud, S3 storage with Garage or RustFS |
| VPN | WireGuard with wg-easy, OpenVPN Access Server |
| Voice and media | TeamSpeak, Jellyfin |

## What your customers get

- **One page for everything.** The same clear page for all thirteen systems, in seven languages, on the phone as well: state, use, address, user name and password, each with a button to copy it.
- **They do it themselves.** Mailboxes and forwardings, buckets, VPN devices, privilege keys: made and deleted in the shop, always within what they bought.
- **A code for the phone.** A WireGuard device is scanned from the screen and connected.
- **The records for their domain.** With mail, the shop shows exactly what belongs into the domain, ready to copy.
- **Straight in.** cPanel and Froxlor open signed in, with one press.

## What you get

- **Tested before you sell.** One press on Test Connection, and the shop says in words what is wrong with the address, the key or the certificate.
- **Nobody takes a domain that is not theirs.** If you like, a customer first shows with a record that the domain is theirs. The shop looks for it by itself and then goes on.
- **Nothing twice, nothing lost.** If a server does not answer, the shop first looks whether the account is already there, and tries again later by itself.
- **Time to come back.** When a service ends, the account is closed at once and deleted only after some days. You choose how many.
- **All accounts in one list**, with state, server and use, and a search.

<!-- pictures -->
## In pictures

### Mail for a domain

The way in, what is used, and the records that belong into the domain.

![The page of a mail service](art/mail.webp)

### Mailboxes, made by the customer

As many as the product contains, each with its own size.

![The mailboxes of a domain](art/mailboxes.webp)

### A website, one press away

Sign in opens the panel of the website directly.

![The page of a website](art/website.webp)

### Scan it, connected

Every device has its own file and a code for the phone.

![The devices of a VPN with a code to scan](art/devices.webp)

### Buckets within the plan

Customers divide their storage as they like. It never becomes more than they bought.

![The buckets of an S3 storage](art/buckets.webp)

### Is the domain theirs?

One record shows it. The shop looks for it by itself.

![A domain that waits for its record](art/domain.webp)

### Every account in one list

Its state, its server and how much is used.

![The list of all accounts](art/accounts.webp)

### All your servers

Test each one with one press.

![The servers of a shop](art/servers.webp)

### Thirteen systems

What each one can do, in one sentence.

![The list of systems](art/systems.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install hosting` on the command line. By hand:
<!-- /way -->

1. Upload the zip in the administration of your shop, or let `blx` do it.
2. Open **Servers**, make a new one and choose **BloxentHosting**. Choose the system, and the form shows what this system needs.
3. Press **Test Connection**.
4. Make a product, choose this server, and set what it contains: the package, or gigabytes, mailboxes, devices, slots.

## Good to know

- The shop needs an account with the rights of an administrator on your system. Keep that system up to date.
- The password a customer sees is the one the shop has set. If somebody changes it in the system itself, the shop does not know the new one.
- When an account is deleted, everything in it is gone, buckets and mailboxes included. Until the days are over, you can bring it back.
- CloudPanel has no interface for shops. The shop signs in over SSH and uses the commands of CloudPanel. It has no word for pausing a website, so the shop puts the page of the web server aside and brings it back unchanged.
- With Jellyfin you sell a number of screens at the same time. Please offer only media that you may show.
- For cPanel, DirectAdmin, Plesk, Enhance, Virtfusion and Virtualizor Paymenter brings extensions of its own. For virtual machines there is [Machines](https://github.com/bloxent/paymenter-machines).

## Tried, and not tried

Tried: every system against a rebuilt one, made after its official description or its source code. Orders, pausing, changes, the end and the way back, wrong keys, servers that are silent, busy or answer with a foreign web page, accounts that are full, and names that somebody else already has. All pages were walked in a real browser, on a computer and at the size of a phone.

Not tried: a real server of any of the thirteen systems, because we run none of them. Please order one product yourself, pause it and end it before you sell it. If something is odd, [write to us](https://github.com/bloxent/paymenter-hosting/issues).

## Tests

`tests/run.sh <container>` runs them in a local Paymenter and rolls everything back.

Bloxent by Zrzur. See `LICENSE`.
