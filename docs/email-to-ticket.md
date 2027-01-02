# Email to ticket

Customers answer a ticket by replying to the email they got. New emails to your support address can open a ticket too. Other help desks call this email piping.

You connect one mailbox, such as `tickets@example.com`. CommunityDesk reads new emails from it over IMAP and adds them to the right ticket.

* [What you need](#what-you-need)
* [Connect Zoho Mail](#connect-zoho-mail)
* [Connect Gmail or Google Workspace](#connect-gmail-or-google-workspace)
* [Connect another provider](#connect-another-provider)
* [Test it](#test-it)
* [How fast emails arrive](#how-fast-emails-arrive)
* [What happens to each email](#what-happens-to-each-email)
* [Emails that wait for approval](#emails-that-wait-for-approval)
* [Text and attachments](#text-and-attachments)
* [Change the password or disconnect](#change-the-password-or-disconnect)
* [Problems and solutions](#problems-and-solutions)
* [Security and privacy](#security-and-privacy)
* [Limits](#limits)
* [For developers](#for-developers)

## What you need

* **A mailbox only for the help desk.** With new tickets turned on, every email from a person becomes a ticket, so do not use your personal inbox.
* **IMAP access** with a user name and password. Zoho Mail, Gmail and most web hosts offer it. Microsoft 365 is not supported yet, because it only allows OAuth.
* **A site that can send email.** Customers can only reply to emails that reach them. If your emails go missing or land in spam, set up an SMTP plugin first.
* **The admin role** in the help desk. Agents cannot see or change the connection.

The settings are in the help desk under **Settings**, in the card **Email to ticket**.

## Connect Zoho Mail

1. Sign in to Zoho Mail as the user of the support mailbox. Open the mail account settings and turn on **IMAP access**. New free Zoho accounts do not include IMAP.
2. The same page shows the name of the incoming server. Choose the provider that fits:

   | Server in Zoho | Email provider in CommunityDesk |
   | --- | --- |
   | `imappro.zoho.com` | Zoho Mail with your own domain |
   | `imap.zoho.com` | Zoho Mail, personal address |
   | Any other, such as `imappro.zoho.eu` | Web host or other provider, then enter that name |

3. Create an app password. Open [accounts.zoho.com](https://accounts.zoho.com), then **Security**, then **App Passwords**. If the option is missing, turn on multi factor authentication first.
4. Enter the email address and the app password in CommunityDesk and click **Test and connect**.

**Check the account first.** The app password must come from the account that owns the support mailbox. A password made while signed in as another user is refused.

## Connect Gmail or Google Workspace

1. Turn on two step verification in the Google account of the support mailbox.
2. Create an app password in the same Google account. Your normal password does not work.
3. Choose **Gmail and Google Workspace**, enter the address and the app password, and click **Test and connect**. The spaces that Google shows in the password do not matter.

In Google Workspace an administrator can block app passwords. Then this mailbox cannot be connected.

## Connect another provider

1. Look up the **IMAP server** in the help of your email provider or in your hosting panel, for example `imap.example.com`.
2. Choose **Web host or other provider** and enter the server, address and password.
3. Fill in **User name** only when it differs from the email address.

The connection always uses port 993 with encryption, and the certificate of the server must be valid.

**If the support address is an alias** of another mailbox, enter the alias as the email address and the main address as the user name. CommunityDesk then reads all new emails of the main mailbox, so turn off **New emails open a ticket**.

## Test it

Only emails that arrive after you connect are read. Older ones are left alone.

1. Send an email to the support address from a personal address that does not belong to a team member.
2. Click **Check now** in the settings. A new ticket appears.
3. Answer the ticket as an agent.
4. Reply to that answer from your email app, then click **Check now** again. Your reply is in the ticket with the label **By email**.

## How fast emails arrive

CommunityDesk asks WordPress to check the mailbox every minute. How often that really happens depends on your server.

| Your site | What to expect |
| --- | --- |
| No cron job on the server | A check runs when someone visits the site, at most once a minute. A quiet site waits for its next visitor |
| A cron job every 5 minutes, common on managed hosting | Up to 5 minutes |
| A cron job every minute | About a minute |

**Check now** reads the mailbox right away. The settings show when it was checked last.

To set up a cron job, add this in your hosting panel and use your own address:

```
* * * * * curl -s "https://example.com/wp-cron.php?doing_wp_cron" > /dev/null 2>&1
```

A check without new emails is usually done in less than a second and runs in the background, so visitors do not notice it. Two checks never run at the same time. Each one handles up to 25 emails, the rest follow in the next check.

## What happens to each email

| Email | Result |
| --- | --- |
| Reply from the requester or a person in CC | Added to the ticket. The ticket opens again, also from the archive or trash, and the team is notified |
| Reply with a doubtful sender | Waits for approval, see below |
| New email, **New emails open a ticket** is on | Opens a ticket. The sender gets the same confirmation as from the support page, and auto assign works as usual |
| New email, the setting is off | Not added. The sender gets a link to your support page, at most once a day |
| Reply from a team member to a notification | Not added. They get an email with a link to the ticket, at most once a day |
| Out of office reply, newsletter, bounce or other automatic email | Ignored |
| Email from a sender with a ticket in the Spam folder | Ignored |
| Email sent from the address in **From email** in the settings, or from the support address itself | Ignored, to prevent endless loops |
| More than 20 emails from one sender in an hour | The rest is ignored |
| Email larger than 25 MB | Ignored |

Ignored emails stay in your mailbox. Only the inbox is read, so emails your provider moved to its spam folder never reach the help desk.

## Emails that wait for approval

The sender of an email is easy to fake. CommunityDesk therefore looks for two things:

1. The email carries a secret of the ticket. It is in every email about the ticket and comes back with the reply.
2. The sender is the requester or in CC.

With both, the reply is added right away. With only one, it shows in the ticket as **Waits for approval**. This is often harmless, for example when a customer replies from a second address or a colleague answers a forwarded email.

* **Add to ticket** turns it into a normal customer reply.
* **Delete** removes it and its files from the help desk. The email stays in your mailbox.

Customers never see an email that waits. If you do not know the sender, ask the customer in the ticket before you share anything private.

## Text and attachments

* The older conversation below a reply is cut off. Agents open it with **Show quoted text**.
* When someone writes between the quoted lines, everything is kept, so no answer is lost.
* Emails are added as text. Bold text, colors and tables are not kept.
* Files follow the rules under **Customer attachments** in the settings: allowed types, number and size. The ticket history names each file that was not saved, and why.
* Small images inside the text, under 10 KB, are skipped. They are nearly always logos of a signature.

Emails to customers start with the line "Write above this line to reply by email". It marks where the reply ends, so please keep it.

## Change the password or disconnect

* **The password changed:** the settings show an error and a field for the new password. After you save it, emails that arrived in the meantime are still added.
* **Disconnect** stops reading and deletes the saved password. Tickets stay, and customers can reply on the support page. When you connect again, reading starts with emails that arrive from then on.
* Deactivating the plugin stops the checks. Deleting it removes the connection.

## Problems and solutions

**The mail server refused the login**

* Use an app password, not your normal one.
* Create it in the account that owns the support mailbox, not in your own.
* Compare the server name with the one your provider shows.
* Check that IMAP is on for this user. An administrator can block it for the whole organization.
* Wait a few minutes before you try again. Many failed logins can lock an account.

**Could not connect to the server**

* Check the server name for typing mistakes.
* Some web hosts block outgoing connections on port 993. Ask your host to open it.

**A reply is not in the ticket**

1. Click **Check now**. The next scheduled check may only be some minutes away.
2. Look in the mailbox. If the email is in the spam folder, move it to the inbox and mark it as not spam. If it still does not arrive, ask the sender to send it again.
3. Look in the ticket for a message that waits for approval.
4. Check that the sender is not a team member and that the address is not the one in **From email**.
5. Check that no ticket of this sender is in the Spam folder.

**Customers do not get our answers**

This is about sending, not about this connection. Set up an SMTP plugin, and use a **From email** of your own domain.

**The settings show an error**

CommunityDesk tries again by itself and waits longer after each failure, up to one hour. **Check now** tries right away.

**The saved password can no longer be read**

The security keys in `wp-config.php` changed, for example after a move. Disconnect and connect the mailbox again.

## Security and privacy

* The mailbox is opened read only. Emails are not changed, deleted or marked as read.
* The password is encrypted with the security keys of your site and never sent to the browser.
* CommunityDesk connects directly from your site to your mail server. No other service sees your emails.
* Emails are saved in your WordPress database, attachments in your uploads folder.
* AI agents cannot read or change the connection, and cannot approve emails.

## Limits

* One mailbox per site.
* No Microsoft 365 and Outlook.com mailboxes yet. Customers can use any email app, this is only about your own mailbox.
* A reply to an old email of a merged ticket goes to the old ticket and opens it again.
* Required custom fields are not asked in an email.

## For developers

* The filter [`communitydesk_incoming_email`](php-hooks.md) can change an email or ignore it, for example for a spam check.
* REST routes for the connection and for approval are in [rest-api.md](rest-api.md).
* Tickets from email have the source `email`.
* The check runs on the cron hook `cdesk_check_mailbox`.
