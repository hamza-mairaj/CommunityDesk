# Tests

PHPUnit tests that run against real WordPress, and JavaScript tests that run the admin app in a simulated page (`tests/js`, Node and jsdom). They are not shipped with the plugin.

## Running

```
composer install
npm install
composer test
npm test
composer test:regression
vendor/bin/phpunit --filter test_merge
```

`composer test` runs everything, `npm test` only the JavaScript tests.

The tests wipe their database on every run, so they use their own, `communitydesk_tests`, never the one of a site. Uploads go to `tests/.tmp`. Create the database once:

```
CREATE DATABASE communitydesk_tests;
```

The defaults fit the maintainer's Local site, which must be running. Elsewhere, set these environment variables: `CDESK_TEST_WP_PATH` (WordPress folder), `CDESK_TEST_DB_HOST`, `CDESK_TEST_DB_USER` and `CDESK_TEST_DB_PASSWORD`.

## Where tests go

One file per area. Add to the matching file, and create a new one only for a new area.

| File | Covers |
| --- | --- |
| `TicketsTest.php` | Creating, replying, updating, merging, deleting, listing, custom fields |
| `PriorityTest.php` | Priority by user role, priority sort |
| `TeamTest.php` | Members, their profile and the name customers see |
| `ViewsTest.php` | Saved views |
| `PortalApiTest.php` | Public form and customer portal routes |
| `PortalAccessTest.php` | Who can read a ticket on the portal, private links |
| `MailboxTest.php` | Replies and tickets by email, approval, mailbox connection |
| `MailParserTest.php` | Reading raw emails, cutting quoted text |
| `ImapTest.php` | Talking to a mail server |
| `AdminApiTest.php` | Admin routes and permissions |
| `McpTest.php` | AI agent tokens, tools and limits |
| `EmailsTest.php` | Email templates and placeholders |
| `UploadsTest.php` | Attachments, limits, folder protection |
| `js/canned.test.js` | Canned replies screen |
| `js/views.test.js` | Filters, sorting and saving views |
| `js/placeholders.test.js` | Placeholders on the email, canned reply and Docs screens |
| `js/hash-menu.test.js` | Typing # in a reply to insert a canned reply |
| `js/messages.test.js` | Message HTML in the ticket screen |
| `js/mailbox.test.js` | Mailbox settings, emails that wait for approval |
| `js/new-ticket.test.js` | User search in the new ticket form |
| `js/helpers.js` | `startApp()`, opens a screen with a fake server |
| `TestCase.php` | Shared helpers: `ticket()`, `member()`, `api()`, `mcp_tool()`, `mailed_to()` |

## Rules

1. Every bug fix comes with a regression test. Write the test first, see it fail for the right reason, then fix the bug.
2. A regression test lives in the file of its area, has `@group regression` (in JavaScript, a name that starts with `regression:`), and a comment that says what went wrong and which version fixed it.
3. New features and changed behavior get tests in the same change. Always cover permissions, tokens and input from visitors.
4. Test what a user or add-on would notice, through the REST routes or the public API where possible. Do not test private methods.
5. Name the test after the behavior: `test_only_trash_and_spam_can_be_deleted`.
6. Each test sets up its own data and works alone, in any order. No network calls.
7. When asserting that something is rejected, check the reason too, so the test cannot pass because of an unrelated error.
8. Never delete, skip or loosen a failing test to make it pass. Change one only when the intended behavior changed.

The JavaScript tests do not check layout or styles, and the customer portal script has none yet. Check those in the browser.
