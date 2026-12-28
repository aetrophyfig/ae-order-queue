# A&E Trophy — Changelog

## 5.24.0 — 2026-12-28
- Rush fee: the customer notice, the rush date notice and the popup message can have links, written [More info](https://www.aetrophy.com/faq/#rush-orders). They open in a new tab, so the customer's order form stays put.

## 5.23.3 — 2026-12-20
- Plugins page: one "View details" link, now the update checker's. Its pop-up shows the version waiting on GitHub, so you can read what changed before updating; it keeps the plugin's description and FAQ. Staff who can't install plugins still get the Changelog link.

## 5.23.2 — 2026-12-20
- Plugins page: removed the duplicate "View details" link the update checker added.

## 5.23.1 — 2026-12-20
- Test release to confirm updates arrive from GitHub. No other changes.

## 5.23.0 — 2026-12-20
- Updates from GitHub (github.com/aetrophyfig/ae-order-queue, branch "stable"): new versions show on Dashboard > Updates like any plugin, and "Enable auto-updates" works. Uses the bundled Plugin Update Checker library (MIT) in lib/.

## 5.22.6 — 2026-12-18
- Rush fee: the slide-out mini cart shows a "Rush Fee" line with the amount under the Subtotal (the Cart page and checkout already showed it).

## 5.22.5 — 2026-12-18
- Rush fee: products with their own production time are left out (no notice under DELIVERY BY, no popup, no fee). By default any product whose order form mentions "business days for production" is left out; the text can be changed, and more forms can be ticked, in Settings → Rush Fee → Leave out products.

## 5.22.4 — 2026-12-18
- Rush fee: once a rush date is picked, the red rush notice replaces the general notice under the date picker instead of showing under it. Its wording can be changed in Settings → Rush Fee → Rush date notice.

## 5.22.3 — 2026-12-18
- Rush fee: the popup's title, message and both buttons can be changed in Settings → Rush Fee ({date}, {days}, {percent} and {fee} are filled in).
- Rush fee popup: the × in the corner is a proper round close button now (the theme was squashing it).

## 5.22.2 — 2026-12-18
- Rush fee: picking a rush date on a product page now opens a window ("Rush date selected") with "Change date" (clears the date and reopens the calendar) or "Keep date and add 20% fee". The red line under the date picker stays as a reminder.

## 5.22.1 — 2026-12-17
- Settings: new "Undo status changes" section to turn the Undo button off and set how long it lasts (5–120 seconds). Now 15 seconds by default.

## 5.22.0 — 2026-12-17
- Status changes can be undone for 30 seconds. The new status is saved right away, but the emails it would send wait 30 seconds. A red Undo button with a countdown sits at the bottom right of the screen (it stays put while you scroll). Undo puts the status back and nothing is emailed. When the time is up the emails go out. Leaving the page sends them right away (and the site sends any still waiting within a minute, in case the page never got the chance).
- The "Change status to" menu slides down out of the status button.

## 5.21.1 — 2026-12-17
- Order preview: links in the products list (like a customer's uploaded file) open in a new tab, so you don't lose the board.

## 5.21.0 — 2026-12-16
- New-chat alerts for Tidio: when a customer sends a message in the chat on aetrophy.com, the Tidio button on the board turns red and pulses ("New chat"), the browser tab title blinks, a short chime plays (once you've clicked the page), and a desktop notification pops up (the browser asks permission the first time you open the Tidio panel). Clicking the notification brings up the board with Tidio open. Opening the Tidio panel clears the alert. Works while the board tab is in the background (checks every 10 seconds). Website chat only, not Messenger, Instagram or email.
- Tidio no longer waits for your first click: if it was on, it starts again as soon as the board opens.

## 5.20.2 — 2026-12-16
- Order preview, proof section: the white highlight on "Upload and email for approval / Upload only / Email message only" now slides smoothly to the new choice instead of jumping.

## 5.20.1 — 2026-12-14
- Production view: the page controls only show below the list (Admin keeps them above and below).

## 5.20.0 — 2026-12-14
- Board: a "Show … per page" box at the bottom left, in both views (25 to start). Each person's number is remembered for them. Production now has pages too, with the same page buttons as Admin; a new search or name filter goes back to page 1. The Settings number is now the starting point for anyone who hasn't picked their own.

## 5.19.5 — 2026-12-14
- Order preview: the payment page link now reads "Open in incognito/private window".

## 5.19.4 — 2026-12-14
- Order preview: the payment page link now reads "OPEN IN INCOGNITO/PRIVATE BROWSER".

## 5.19.3 — 2026-12-14
- Order preview: hovering "Open payment page" says to right-click and open it in an incognito/private window.

## 5.19.2 — 2026-12-14
- Order preview: unpaid orders show "Customer payment page" at the bottom of the billing details, with the same pay link customers get in their emails (opens in a new tab) and a Copy link button for pasting into a private/incognito window.

## 5.19.1 — 2026-12-14
- History: invoice emails now get the eye too, so you can see the email that went out. That covers ones sent from the board's Send email window and ones sent with Print Invoices/Packing Lists' own "Email invoice" (from now on; older invoice emails weren't recorded).

## 5.19.0 — 2026-12-13
- Much lighter on the server: open boards and Item Request pages no longer load WordPress every 15–20 seconds to ask "anything new?". They check a tiny file instead (in uploads/ae-oq-live/, holding only a random code) that changes whenever an order, claim, setting or request changes, and only load new data when it did, plus a full refresh every 2 minutes. Changes show up within about 10 seconds, as fast as before or faster. If the file can't be written or read, the pages go back to the old way on their own.

## 5.18.5 — 2026-12-04
- Phone Orders screen: the Secondary Email box is half as wide (it ran all the way across).

## 5.18.4 — 2026-12-04
- Phone Orders screen: the empty Secondary Email box now says "Enter one email, or several separated by commas" instead of "name@example.com".

## 5.18.3 — 2026-12-04
- Phone Orders screen: a little space between the "Secondary Email" label and its box (it sat right against the label, especially in Firefox).

## 5.18.2 — 2026-12-04
- Order preview: "Secondary email" always shows ("none" when empty) with a Change button, like Email and Phone. It saves on this order only; leave it empty to remove it. The change is noted on the order and in History.

## 5.18.1 — 2026-12-04
- Phone Orders screen: the "Secondary Email" box is now a one-line box the same height as the others, with no resize corner. Enter doesn't add a new line, and line breaks in pasted text become commas.

## 5.18.0 — 2026-12-04
- New: Secondary Email. Fill in the "Secondary Email" field on the Phone Orders screen (several addresses can be separated with commas) and that person gets every customer email for the order too (invoice, status emails, notes, completed...), on the same email as the customer. The order preview's proof box and the board's Send email window start with both addresses filled in; remove one there to leave it off that one email. The order preview shows the secondary email under the customer's email. Empty field: nothing changes.

## 5.17.3 — 2026-12-03
- Confirmation windows: buttons are right-aligned again, with Cancel on the left and the action (red when it deletes or discards something) on the right. Message text is a softer grey under the bold question.

## 5.17.2 — 2026-12-03
- Every confirmation window has the same cleaner layout: a plain-case question as the title (no more all caps), a short message, then the action button followed by Cancel, all left-aligned, with an × in the corner. Action buttons say exactly what happens ("Release order", "Take over order", "Change creator", "Discard message", "Delete orders", "Send proof"...). The Item Request page's two browser pop-ups (adding a duplicate item, deleting from the history) now use the same window, and the proof page's delete windows got the ×.

## 5.17.1 — 2026-12-02
- Rush fee: optional minimum and maximum fee (Settings → Rush Fee), each with its own on/off box. The percentage is raised to the minimum on small rush orders and capped at the maximum on big ones.

## 5.17.0 — 2026-12-02
- New: Rush fee for website orders (Settings → Rush Fee, off until you turn it on). Items whose "DELIVERY BY?" date falls within the rush window (2 business days) add a surcharge (20% of those items' price) as one fee line at the cart and checkout. Business days and a start time for each day of the week (after it, today no longer counts), closed dates for holidays, the fee's name, whether it's taxed, and the notice shown under the date picker are all set there. Rush items show a "Rush Fee: 20%" line in the cart and on the order. Product pages also say right away when the date picked is a rush date. Orders created in the backend are never charged.

## 5.16.12 — 2026-12-02
- Proof emails: really keeps a message with blank lines inside its shaded box now (5.16.11 still let a blank line split it).

## 5.16.11 — 2026-12-02
- Proof emails: a message with blank lines in it now stays together in its shaded box. Before, a blank line split it and the text after it (like "Thanks!") ended up outside the box.

## 5.16.10 — 2026-12-01
- Item Request: the page always opens on the List tab, instead of the tab you had open last time.

## 5.16.9 — 2026-11-30
- Proof page: the view-times list keeps the newest view at the top but numbers them the right way round: the newest is the highest number (view 4 of 4), counting down to the first.

## 5.16.8 — 2026-11-30
- Proof page (staff only): "Viewed N times" is now a button. Click it to see the date and time of each customer view, newest first. Times are recorded from this version on; views from before show as "earlier views". Dates there use the 11/30/26 format.

## 5.16.7 — 2026-11-30
- Order preview, proof section: the status line shows when the proof was sent ("Version 1 sent 11/30/26 4:50 pm · ..."), and every date in that section uses the shorter 11/30/26 format.

## 5.16.6 — 2026-11-30
- History: the "Everyone" list shows staff only. Customers were showing up because emails a signed-in customer set off on the website (checking out, paying an invoice) were logged under their name; those are now logged as no one.

## 5.16.5 — 2026-11-30
- History: an email that went out with another change (a proof or message sent, a customer's approval or change request, a status change, a new order) no longer gets its own "Email" line as well. That change's eye still shows the email. Emails that failed to send still get their own line, and choosing Action → "Email" still lists every email.

## 5.16.4 — 2026-11-30
- Order preview: clicking the × (or anything else) right after clicking in the "Optional message to the customer" box now works the first time. The box shrinks back only after the click is done, so it no longer moves things out from under the mouse.
- Order preview: closing with the × or Esc while a message is typed in that box (and not sent) asks "Discard your message?" first, with "Keep editing" and "Discard and close".

## 5.16.3 — 2026-11-30
- Order preview: the resize corner on the "Optional message to the customer" box now works. Drag it to make the box taller (it still starts small and opens up when you click in it).

## 5.16.2 — 2026-11-30
- The shipping-method tag now shows in the "Change status to" pop-up on the board too (every row), not just in the order preview.

## 5.16.1 — 2026-11-30
- Order preview: the "Change status to" pop-up shows the order's shipping method (Local Pickup, UPS/USPS, Free shipping, Delivery...) as a small tag at its top right.

## 5.16.0 — 2026-11-30
- Orders board, Admin view: a "Tax exempt" switch at the end of the status tabs. Click it to show only orders marked tax exempt (within whichever status tab is selected, and it works with search); click it again to turn it off.

## 5.15.6 — 2026-11-30
- Proof page: the approve label now reads "Enter your name and press 'Approve proof' to accept the proof as shown".

## 5.15.5 — 2026-11-30
- Order preview: the product table has a Price column (the price of one item, before any discount), between Product and Quantity.

## 5.15.4 — 2026-11-27
- Orders board: "Go to WooCommerce Orders", "Create Order" and "Refresh" are shorter, the same height as the Production / Admin switch.

## 5.15.3 — 2026-11-27
- Faster Proofs page: it now loads only the orders still in production and their current proofs (two database queries), instead of every proof ever sent and each of its orders one by one. It would otherwise have kept getting slower as proofs pile up.
- Tidy-up: removed styles for parts of the board that no longer exist, a one-time settings fix from version 3.27.0 that had long since run, and comments that had drifted away from the code they describe (since the 5.11.0 split). Comments and help text now say "History" and "Send proof" where they meant the old names.
- The plugin's details pop-up describes the newer features (status from the preview, upload only / message only, staff notes on the proof page, the Dashboard box).
- The plugin header now states what it needs: WordPress 6.4 or newer and PHP 7.4 or newer.

## 5.15.2 — 2026-11-27
- Tables: the column-title row is shorter.

## 5.15.1 — 2026-11-27
- Order preview: clicking "Upload only", "Email message only" or "Upload and email for approval" no longer makes the preview window jump.

## 5.15.0 — 2026-11-27
- A more modern look across the plugin, with nothing moved: every column, button and window is where it was. Tables are one rounded card with a quiet header and no zebra stripes; status, Working and Net 30 badges are rounded pills; the Production / Admin switch and the status tabs are cleaner; small buttons, pop-up windows, confirm windows and the order preview have rounder corners and softer shadows. The proof-highlight colours (orange = sent, green = approved) and claim colours are unchanged.
- Order preview, Customer proof: the three send choices now look like one switch (same choices, same place).
- Customer proof page: softer cards, rounder buttons and boxes, same layout.
- The look lives in one file (assets/modern.css), so it can be undone in one step.

## 5.14.3 — 2026-11-25
- Small behind-the-scenes tidy-ups.

## 5.14.2 — 2026-11-25
- Small behind-the-scenes tidy-ups.

## 5.14.1 — 2026-11-25
- Small behind-the-scenes tidy-ups.

## 5.14.0 — 2026-11-25
- The Log page is now called "History" (menu, page title, Settings > "History cleanup", help text). The Log column on the board is unchanged.

## 5.13.2 — 2026-11-24
- Log email pop-up (and any other window using the same title bar): the × is back at the top right. 5.13.0 had left it next to the title.

## 5.13.1 — 2026-11-24
- Order preview: removed the ▾ from the status button so it matches the other status buttons.

## 5.13.0 — 2026-11-24
- Order preview: the status badge moved to the top left, right after the order number, and is now a button. Click it for "Change status to" with the same next statuses as the board; picking one saves it straight away (with the usual status emails), refreshes the board, and reloads the preview showing the new status. Works from the board, the Proofs page and the Log.

## 5.12.2 — 2026-11-24
- Orders board on phones: the Tidio button is gone, and Tidio no longer loads in the background there. Computers are unchanged.

## 5.12.1 — 2026-11-24
- WordPress Dashboard: new "A&E Trophy" box at the top with a big "Go to Order Queue" button. Only people who can use the board see it; it can be moved or hidden like any dashboard box (Screen Options).

## 5.12.0 — 2026-11-24
- Proof page, staff only (signed in as A&E staff): an "Add note" box at the top of the Notes section adds a note from A&E Trophy to the version you're looking at. The customer sees it on the page; no email is sent. It's also added to the order notes and the Log.
- Proof page, staff only: a small red × at the top left of every note deletes it, after an "Are you sure?" window that shows the note. Deleting a marked-spot note also removes that spot from the proof. Recorded in the order notes and the Log. Customers never see the box or the ×.

## 5.11.2 — 2026-11-24
- Customer proof: choosing "Upload only" now greys out the message box too (like the email box), and no message is saved with that upload. Your typed text is kept if you switch back.

## 5.11.1 — 2026-11-23
- Customer proof: a chosen file now shows "✓ ready" (instead of "✓ uploaded") once it has finished uploading and is waiting to be sent.

## 5.11.0 — 2026-11-23
- Behind the scenes: the main plugin file (about 4,400 lines) is split into themed files in includes/ (Log, Settings, Orders board data and page, board actions, Order preview, Invoices/pay links, admin pages, extras). Every function was moved unchanged, checked line for line against the previous version, so nothing should look or work differently. Future changes touch smaller files, which lowers the risk of breaking something unrelated.
- Faster Admin view when sorted by Due: the orders are now loaded in one database query instead of one query per order (up to 600).

## 5.10.15 — 2026-11-23
- Order preview: removed the "Customer proof" heading above the proof box to save vertical space.

## 5.10.14 — 2026-11-23
- Customer proof status line is reordered: "Version 2 sent · Viewed once · Changes requested …" (views now come before the proof's status).

## 5.10.13 — 2026-11-23
- Customer proof: the first choice is now "Upload and email for approval". The one hover note over the whole group is gone; each choice has its own short hover note instead.

## 5.10.12 — 2026-11-23
- "Email message only" now shows the "Nobody has this order claimed" warning too (worded for replies: a reply to the message would go to orders@aetrophy.com instead of to you).

## 5.10.11 — 2026-11-23
- "Email message only": the line under the message now reads "Please reply to this email if you have any questions."

## 5.10.10 — 2026-11-23
- Customer proof: "Choose files…" is back to its normal WordPress size (5.10.9 had squashed it). The message box now follows the button's height instead of forcing its own.

## 5.10.9 — 2026-11-23
- Customer proof: the message box now starts exactly as tall as the "Choose files…" button beside it (30px), then opens up when you click or type in it.

## 5.10.8 — 2026-11-23
- Order preview, Customer proof: "Choose files…" now sits on the same line as the message box, which starts as a single line and opens up when you click or type in it. Hovering the email box says "Separate multiple emails with a comma".
- New third choice, "Email message only": emails just the typed message to the address(es) in the box, with no proof and no link (the files button hides, the button reads "Send message"). It is added to the order notes and to the Log as an Email line.

## 5.10.7 — 2026-11-23
- Order preview, Customer proof: the "Send to" tick box is now two radio buttons, "Upload and email" and "Upload only" (hover for a short explanation). The "Separate multiple addresses with commas" note is gone (the placeholder still shows the format, and the one-email-or-separate choice still appears when you type a second address). Choosing "Upload only" greys out the address box and the button reads "Upload proof".

## 5.10.6 — 2026-11-23
- Order preview, Customer proof: the button is now "Send proof" ("Send revised proof" once one has gone out; "Upload proof" when "Send to" is unticked) and sits at the right end of the "Send to" row. "Separate multiple addresses with commas." moved to the left, just under the email box.

## 5.10.5 — 2026-11-23
- Proof emails to staff (approved / changes requested / new note): Reply-To is now the customer's email address, so hitting Reply writes to the customer. The email still comes from the store address, and the customer's name shows as the sender name.

## 5.10.4 — 2026-11-23
- Order preview pop-up: removed the "Invoice Number" line (the order number is already in the title), saving a row of height.

## 5.10.3 — 2026-11-23
- Order preview pop-up: no more small jump when the window locks in place for resizing (it grew by its 2px border), and it can no longer lock while "Loading…" is still showing.

## 5.10.2 — 2026-11-23
- Order preview pop-up: the first grab of the bottom-right resize corner now works straight away (it used to need a second try).

## 5.10.1 — 2026-11-23
- Order preview pop-up: when you drag the window taller, the customer-notes list in the Customer proof section now grows with it instead of staying a small scrolling box. Making the window shorter again shrinks it back.

## 5.10.0 — 2026-11-23
- Log: every email about an order now gets its own "Email" line the moment it is sent: WooCommerce's customer emails (status emails, invoices, customer notes…) and this plugin's proof emails (to the customer, and to staff when a customer answers). The line shows the subject and who it went to, and is marked NOT SENT (in red) if sending failed. Filter by "Email" in the Action list.
- Log eye buttons are now exact instead of guessed: an Email line opens exactly that email, and a status change, proof or new order shows the email(s) logged with it. Status changes that didn't send anything no longer show an eye that leads to "No email found". Entries from before this update still search WP Mail Logging by time and order number as before.
- Email pop-up: To, Cc/Bcc/Reply-To, sent time with a Sent / Not sent badge (with the error), which WooCommerce email it was, attachments, and Email / Plain text / Headers views. The email is shown at its full height instead of in a small scrolling box. If WP Mail Logging no longer has an email's content, the pop-up still shows who it went to and the subject, and says why the rest is missing.
- Database: the log table gets one new column (updated automatically).

## 5.9.3 — 2026-11-23
- Orders board, Creator column: click the creator's badge (or "Web" / "—") to open "Change creator to" with everyone who uses the board (the current creator is greyed out) plus "Nobody (clear)". Picking someone asks "Are you sure you want to change the creator of Order #… from … to …?" and only saves after "Yes, change creator". The change is added as a private note on the order and to the Log ("Creator changed", with from → to).

## 5.9.2 — 2026-11-23
- Proof page on phones: whole-page pinch-zoom is back (5.9.1 turned it off). Testing on an iPhone showed that turning it off only blocked zooming while the page was still, and did not stop the case it was meant for (a pinch that lands while the page is still gliding from a scroll), which iOS handles itself before any web page sees it. Pinching inside the viewer still zooms only the proof, and text boxes stay 16px on phones so tapping one doesn't zoom the page in.

## 5.9.1 — 2026-11-23
- Proof page on phones: the page itself no longer pinch-zooms at all (CSS touch-action, which iPhones respect even when the pinch lands while the page is still gliding from a scroll, unlike scripts). Pinching inside the proof viewer zooms the proof as before. Safari's page-zoom gestures are blocked on the whole proof page. Text boxes are 16px on phones so tapping one never zooms the page in.

## 5.9.0 — 2026-11-23
- Proof viewer on phones: a two-finger pinch inside the viewer is claimed by the viewer the moment the fingers land, so catching the page while it is still gliding from a scroll zooms the proof instead of the whole page. Safari's own page-zoom gestures (iPhone / iPad) are also blocked inside the viewer. Pinching outside the viewer still zooms the page as usual.

## 5.8.9 — 2026-11-23
- Proof viewer, + / − buttons (and the + / − keys): zooming now keeps the top edge of what you're looking at in place instead of the middle, so the page no longer scrolls under you and the buttons stay under your finger on phones. Pinch, Ctrl + scroll and double-tap still zoom around the spot you point at.

## 5.8.8 — 2026-11-23
- Proof page: proofs with several pages now open at the top of page 1. Since Whole page became the default (5.8.3), the viewer worked out "the page on screen" before the pages had their sizes, so it scrolled down to a later page on desktop.

## 5.8.7 — 2026-11-20
- Proof page: a progress bar under "Loading your proof…". It slides back and forth while the proof is being fetched, then fills up as it downloads with the percentage and size (e.g. "62% · 1.8 MB of 2.9 MB"), counting every file of the proof together. It disappears once the proof is shown.

## 5.8.6 — 2026-11-20
- Faster page loads: the Orders board's styles and scripts (about 110 KB that used to be built into every page load) now live in three files the browser keeps cached between visits: assets/board.css, assets/board.js and assets/preview.js (the order preview pop-up, shared by the Orders, Proofs and Log pages). Their links carry the plugin version, so an update loads the new files straight away. Only the per-user bits (hidden columns, column lines, due-date colors and the board's settings) are still written into the page.

## 5.8.5 — 2026-11-20
- Orders board no longer flashes with odd formatting while loading or on F5: its styles are now sent before the board instead of after it (the browser was briefly drawing the board unstyled), and the rows stay hidden for the split second until they are sorted, filtered and the "End of week" line is placed. Same styles-first fix on the Proofs and Log pages.
- Admin view no longer loads the order list twice when the page opens (it used to draw the rows, then immediately fetch and redraw them).
- The first automatic refresh after opening the board no longer redraws everything when nothing has changed.
- Invoice print links: the security code is made once per board load instead of once per order.

## 5.8.4 — 2026-11-20
- Orders board on phones, expanded card: new "Proof" line with the current version and when it was sent, its status (waiting for the customer / changes requested / approved by whom and when, color-coded), how often the customer viewed it, and an "Open proof" button that opens the proof portal in a new tab. Shows "Not sent yet" when no proof has gone out. The board loads all proofs in one database query.

## 5.8.3 — 2026-11-20
- Proof page viewer: opens on "Whole page" (the whole page fits in the viewer) instead of Fit width, and the Whole page button now comes before Fit width. Double-click / double-tap and the 0 key go back to Whole page; the % label and Fit width still make the page as wide as the viewer.

## 5.8.2 — 2026-11-20
- Orders board on phones: each card has an "Expand" button (next to the proof buttons) that slides open extra details — exact created date and time, the full item list, phone (tap to call), email, shipping, payment and total. Tap "Collapse" to close; open cards stay open when the board refreshes.

## 5.8.1 — 2026-11-20
- Proof page, Request changes box: the button sits right under the text box (like Approve proof), with the "Tip: use Mark a spot or Draw…" line beside it on the right.

## 5.8.0 — 2026-11-20
- New "Proofs" page in the A&E Trophy menu (between Orders and Item Request): the current proof of every order still in the production queue, filterable by Waiting for the customer / Changes requested / Approved (with counts). Each row shows the order (number and eye open the order preview), customer, proof version and files, when and by whom it was sent, status (with approver name and time), customer views, who has the order claimed, due date, and a Proof portal button.

## 5.7.6 — 2026-11-20
- Order preview footer: Claim (or "Take over…" / "✓ Claimed by you") on the bottom left; Open order, Duplicate order and Edit order on the bottom right.

## 5.7.5 — 2026-11-20
- Proof page: the "Hold CTRL key and scroll to zoom" message shows whenever the mouse wheel is used over the proof, including when the proof fits in the viewer or is at its top/bottom and the page scrolls instead.

## 5.7.4 — 2026-11-20
- Proof page (staff only): the view counter sits right next to the "Proof for Order #…" heading instead of in the header.

## 5.7.3 — 2026-11-20
- Proof views: each customer visit to a proof version is counted (staff visits are not; a refresh from the same connection within 10 minutes counts once; email link-scanners that don't open the page in a browser aren't counted). Staff see "👁 Viewed 3 times · last Nov 20, 2026 1:30 pm" at the top right of the proof page and in the order preview's proof status line ("Not viewed yet" before the first visit). Customers don't see the count.
- Database: proof versions get "views" and "last view" columns (added automatically on update).

## 5.7.2 — 2026-11-20
- When a customer approves a proof or asks for changes on an order nobody has claimed, the notice now goes to the store address (orders@aetrophy.com, the WooCommerce "From" address) instead of nobody. The email says nobody had the order claimed. Claimed orders still notify the claimer only; the proof page footer still shows no email address for unclaimed orders.
- The "Nobody has this order claimed" window and the plugin details say where those emails go.

## 5.7.1 — 2026-11-20
- Log: proof lines that sent an email ("Proof link emailed to …", "Proof link emailed again to …", and the customer approved / requested changes lines) get the eye button in Details to show the email that went out (from WP Mail Logging).

## 5.7.0 — 2026-11-20
- Proof box: picked files start uploading to the site straight away, with a progress bar and "✓ uploaded" for each, so "Upload and send" only has to save and email. Pressing it while a file is still uploading waits for it ("Finishing upload…") and then carries on. Taking a file off the list (×) stops or deletes its upload. Files picked but never sent are deleted from the site after a day.
- Proof box: click a file's name to open that exact file in a new tab and check it before sending.

## 5.6.10 — 2026-11-20
- Proof page: after Approve proof or Request changes, the page reloads at the top so the new status banner is the first thing the customer sees.

## 5.6.9 — 2026-11-20
- Proof emails for claimed orders: sent from the store address with the claimer's name ("Anthony at A&E Trophy" <orders@aetrophy.com>), replying to the claimer (fig@aetrophy.com). Gmail was swapping the claimer's address for the sending account's own (rob@).

## 5.6.8 — 2026-11-20
- Proof emails to customers come from, and reply to, whoever has the order claimed (e.g. "Rob at A&E Trophy" <rob@aetrophy.com>). Unclaimed orders still send from the store's usual address (orders@aetrophy.com).

## 5.6.7 — 2026-11-20
- Shorter proof links: new orders get links like aetrophy.com/proof/62646-k7Qm2x (order number, a dash and a 6-character random code without look-alike characters such as 0/O and 1/l/I). Orders that already have a proof link keep their original long link, so links already sent keep working.
- Guessing protection: after 20 proof links that don't exist are tried from one connection in an hour, that connection gets a "Please wait" page until the hour is up.

## 5.6.6 — 2026-11-20
- Proof page reminder bar: "You have not submitted your changes. Be sure to press the "Request changes" button to submit when done." Button: "Jump to "Request changes" button".

## 5.6.5 — 2026-11-20
- Proof page reminder bar: button reads "Jump to Request Changes"; on computers the bar is wider so the message stays on one line; on phones it is more compact.

## 5.6.4 — 2026-11-20
- Proof page: the scroll pop-up reads "Hold CTRL key and scroll to zoom" (Ctrl works on Macs too).
- Proof page: while marked spots or drawings haven't been sent, a bar at the bottom says "It looks like you haven't submitted your changes. Be sure to scroll down and press the "Request changes" button to submit." with a "Go to Request changes" button. (The browser's own leave-page box can't be reworded; it still appears as a safety net.)

## 5.6.3 — 2026-11-19
- Proof page: the note box for a drawing asks "Spot 1: what should change in the marked area?"

## 5.6.2 — 2026-11-19
- Proof page: the zoom buttons (− % +, Fit width, Whole page, Full screen) moved down to sit right above the viewer, on the right, level with the Mark a spot / Draw buttons on the left. The top line now has just the version and "Open in a new tab". On phones the zoom buttons are the first row above the viewer, with Spot / Draw and "Pinch to zoom." under them.

## 5.6.1 — 2026-11-19
- Proof page on computers: removed the zoom instructions above the viewer ("Zoom with Ctrl + mouse wheel…"). The "Hold Ctrl and scroll to zoom" pop-up still appears when scrolling over the proof; phones still show "Pinch to zoom."

## 5.6.0 — 2026-11-19
- Proof page: freehand marker. Next to "Mark a spot", a "Draw on the proof" button lets customers draw or circle on the proof with a mouse or finger (red by default; blue and green are also offered). Each drawing gets a number and a note, is listed in the Request changes box and is sent with the request, exactly like the pins. Drawings stay on that version for everyone who views it and follow zoom. While drawing on a phone, one finger draws and two fingers still pinch to zoom.
- Staff: drawings are listed as "Spot 3 (Page 1, drawing): …" in the email, the order note and the proof box notes.
- Phones: the buttons read "📍 Spot" and "🖌️ Draw" and the zoom tip reads "Pinch to zoom." so they share one line.
- Database: the pin column now holds drawings too (updated automatically).

## 5.5.6 — 2026-11-19
- Proof page, Request changes box: "…Significant changes differing from the original order request may incur a $5 fee per additional proof."

## 5.5.5 — 2026-11-19
- Proof page on phones: "📍 Mark a spot" and "Pinch or double-tap to zoom." share one line above the viewer (computers keep the longer wording). While marking, the button reads "✓ Done" and the line shows "Tap the spot that needs a change."

## 5.5.4 — 2026-11-19
- Notes on the proof page and in the order preview's proof box are listed newest first. A change request's text and its marked spots stay together in their own order (Spot 1, Spot 2…).

## 5.5.3 — 2026-11-19
- Staff emails: "Open Order #…" opens the Orders board with that order's preview pop-up already open (instead of the WooCommerce order screen). If you're signed out, WordPress asks you to sign in first and then opens it.

## 5.5.2 — 2026-11-19
- Proof page: removed "Pinpoint corrections." beside the Mark a spot button (the click-or-tap instruction still shows while marking). Tip now reads "…above the proof window to pinpoint corrections".
- A change request with marked spots but no typed text no longer adds an empty "(See the marked spots on the proof.)" note; the spots themselves are listed. Notes of that kind saved earlier are hidden.

## 5.5.1 — 2026-11-19
- Proof page: the zoom instructions sit on the right, just above the viewer, with "Mark a spot on the proof" on the left. Wording: "Pinpoint corrections." beside the button and "Tip: use "📍 Mark a spot on the proof" above the proof to pinpoint corrections" in the Request changes box. After a change request the banner reads "You have requested changes. We are working on a revised proof and will email you when it is ready."
- Staff emails (approved / changes requested): two buttons side by side, "Proof Portal" then "Open Order #…"; the plain "Link to proof portal" line is gone.

## 5.5.0 — 2026-11-19
- Proof page: customers can mark spots on the proof. On the newest version (before approval), "📍 Mark a spot on the proof" turns on marking; a click or tap drops a numbered pin and asks what should change there. Pins can be edited or removed, are listed in the Request changes box, and are sent with Request changes (a typed note is now optional when spots are marked). Approving is blocked while unsent spots are on the proof. Leaving the page with unsent spots asks first.
- Sent spots stay on that version for everyone who views it (click a pin to read its note) and follow zoom, Fit width and Whole page. Double-click / double-tap zoom is paused while marking.
- Staff: marked spots appear as "Spot 1 (Page 2): …" in the changes-requested email, the private order note and the proof box notes.
- Database: proof notes get a "pin" column (added automatically on update).

## 5.4.7 — 2026-11-19
- Proof page: larger logo at the top — 84 px tall on computers (was 56) and 70 px on phones.

## 5.4.6 — 2026-11-19
- Proof email: adds the red bold paragraph "ANY ERRORS OVERLOOKED DURING ORDER REVIEW OR PROOF APPROVAL WILL BE CORRECTED AT THE CUSTOMER'S EXPENSE." after the check-carefully paragraph, matching the proof page.

## 5.4.5 — 2026-11-19
- Proof page, Approve box: the check-carefully and print-as-shown sentences are one normal paragraph, followed by a red paragraph: "ANY ERRORS OVERLOOKED DURING ORDER REVIEW OR PROOF APPROVAL WILL BE CORRECTED AT THE CUSTOMER'S EXPENSE."

## 5.4.4 — 2026-11-19
- Proof page and proof email: "Once approved, your order goes to print exactly as shown, and we are not responsible for spelling or grammatical errors after approval."

## 5.4.3 — 2026-11-19
- Proof page, Request changes box: "Note any corrections or adjustments needed here. Changes differing from the original order request may incur a $5 fee per additional proof."

## 5.4.2 — 2026-11-19
- Proof page: smoother scrolling. Once the proof reaches its bottom (or top), the mouse wheel or trackpad moves the page straight away instead of getting held on the viewer. The "Hold Ctrl and scroll to zoom" hint no longer does layout work on every scroll tick, and it hides as soon as the page takes over.

## 5.4.1 — 2026-11-19
- Proof box: a tick box next to "Send to" (ticked by default; hover: "Uncheck to upload the proof to the proof page without emailing anyone"). Unticked, the proof is uploaded to the proof page only: no email, the address box greys out, the button reads "Upload proof", and the confirmation says "No email was sent." A private order note records the upload without email.

## 5.4.0 — 2026-11-19
- Proof page, staff only: when you are signed in as A&E staff (anyone who can manage orders), a red × appears next to each version under the viewer, plus a note that customers don't see it. Clicking it opens a confirmation window; deleting a version moves its files to the Google Drive trash, removes its notes, renumbers the remaining versions 1, 2, 3… and makes the newest one current again. The Proof column follows the newest remaining version (or clears when none are left), and the Log and a private order note record the deletion.

## 5.3.7 — 2026-11-19
- Plugin details (View details): description and FAQ updated for the customer proof portal, the order preview's Claim button, My Account additions and the reload notice.

## 5.3.6 — 2026-11-19
- Sending a proof from the order preview no longer adds a second "Proof marked as sent by …" order note; the "Proof (v1) sent by … to …" note covers it. Marking a proof as sent by hand on the board still adds its note.

## 5.3.5 — 2026-11-19
- Order preview: the customer's email is a plain mailto link again (opens your normal email program; right-click to copy it). The pre-filled Gmail compose and the copied message are gone, replaced by the proof portal.
- Settings: removed the "Customer email (Production view)" section (subject and message). The saved text is dropped the next time Settings are saved.
- Plugin details: removed the Gmail line and its FAQ entry; the Customer proofs line no longer mentions sending a note.

## 5.3.4 — 2026-11-19
- My Account > View order: shows "Due date: November 21, 2026" above the order details when the order has a due date (the same date as the board's Due column: the Order Due Date field, or the earliest "Delivery by" date on the items).
- Proof email and proof page: "spelling or grammatical errors" (was "grammar").

## 5.3.3 — 2026-11-19
- My Account > Orders: "View proof" opens the proof page in a new tab.

## 5.3.2 — 2026-11-19
- My Account > View order: removed the proof status notice. The "View proof" button on My Account > Orders stays.

## 5.3.1 — 2026-11-19
- Proof page: the A&E Trophy logo at the top links back to the website's home page.

## 5.3.0 — 2026-11-19
- My Account: orders with a proof get a "View proof" button (first in the Actions column of My Account > Orders) that opens the proof page. When an order has no proof, nothing changes.
- My Account > View order: a notice above the order details shows the proof's status (ready for review / changes requested / approved) with a "View proof" button.

## 5.2.2 — 2026-11-19
- Proof box file list: the × to remove a file is on the left, and each file's box is only as wide as its name.

## 5.2.1 — 2026-11-19
- Proof box: a "Choose files…" button replaces the browser's file box. Chosen files are listed (with size and an × to remove each), and the button becomes "+ Add another file" so files can be added one at a time as well as several at once.
- Proof box: "Separate multiple addresses with commas." sits to the right of the Upload and send button instead of on its own line above it.

## 5.2.0 — 2026-11-19
- Proofs can have several files. In the order preview, choose more than one file in the file picker (PDF, JPG or PNG; up to 10 files, 25 MB each, 100 MB in all). They upload together as one proof version; each is stored in Google Drive as "Order N - Proof vX (1 of 3) - name". If any file fails, the ones already stored are moved to the Drive trash and nothing is sent.
- Proof page: all files of a version show one after another in the viewer, each labelled "File 1 of 3 · name"; zoom, Fit width, Whole page and Full screen work across all of them. A line above the viewer links to each file to open it in a new tab. Approving or requesting changes covers the whole version.
- Staff side: the proof box says "Version 2 sent (3 files)"; the upload button shows "Uploading 3 files and sending…"; the confirmation, log entry and private order note mention the number of files.
- Database: proof versions get a "files" column for the extra files (added automatically on update).

## 5.1.20 — 2026-11-19
- Consistency pass: "Order #" is capitalized everywhere it is shown (proof emails, staff emails, the order preview's email and notes windows, due date and notes pop-ups, send-email prompts and messages). The default Gmail proof message also says "Order #" (saved messages are not changed).
- Proof page: "Enter your name and click the 'Approve proof' button…"; screen-reader label says "multiple" like the visible hint.
- Small fixes: the proof-send "Could not reach the server." message now adds "Try again." like the rest; an error message now starts with a capital letter; removed leftover text from the old "send a note" option.

## 5.1.19 — 2026-11-19
- Proof page banner: "Please review your proof below, then approve it or request changes."

## 5.1.18 — 2026-11-19
- Revised-proof email: removed "We have made the changes you asked for." It now reads "Your revised proof for order #… is ready for your review."

## 5.1.17 — 2026-11-19
- Proof page on phones: "Version" and "Open in a new tab" share the top line, and the zoom buttons (- % + Fit width, Whole page, Full screen) fill one full-width row below. Touch screens get a short hint ("Pinch with two fingers or double-tap to zoom.") instead of the mouse instructions.

## 5.1.16 — 2026-11-19
- Proof page: the approval warning ("Once you approve, it goes to print exactly as shown…") is now its own paragraph in bold red.

## 5.1.15 — 2026-11-19
- Proof page: after approval the banner adds "Your order is now in our production queue and will be completed by the due date noted on your invoice."

## 5.1.14 — 2026-11-19
- Proof box: clear confirmation when a proof goes out. The button turns yellow ("Uploading and sending…"), then green ("✓ Uploaded and sent"), and when the preview reloads a green line at the top of the proof box repeats what happened (version, and who it was emailed to). Same for "Email link again".

## 5.1.13 — 2026-11-19
- Proof page: scrolling the mouse wheel over the proof briefly shows "Hold Ctrl and scroll to zoom" (Cmd on a Mac) over the viewer, like Google Maps. The wheel still scrolls the proof.
- Proof page: zooming now keeps the exact spot you are pinching (or pointing at) in place, including on phones where the whole page scrolls, so pinching zooms into that spot rather than the whole page.

## 5.1.12 — 2026-11-19
- Proof page: when a customer opens an earlier version, a box under the proof says they are viewing an earlier version and has a "View the newest version" button (approve and request changes are only on the newest version).
- Proof page: content is 85% of the window width (was 80%) on screens wider than 1000 px.

## 5.1.11 — 2026-11-19
- Proof box in the order preview: "Version 1 sent · …".
- Proof page: the viewer is only as tall as the proof (up to the window height), so there is no empty space under the page on tall or portrait screens.

## 5.1.10 — 2026-11-19
- Proofs: every send now adds a private order note: "Proof (v1) sent by …", "Revised proof (v2) sent by …" or "Proof v2 link emailed again by …", with who it went to (and whether as one email or separate ones), any address it failed for, and the message to the customer if one was typed.

## 5.1.9 — 2026-11-19
- Proof page: maximum zoom is now 500%.
- Order preview footer: Open order, Duplicate order and Edit order on the left; a Claim button on the bottom right (or "Take over from …" with a confirm when someone else has it, or "✓ Claimed by you"). Claiming from the preview keeps the chosen proof file and message, and updates the board. Not shown once an order has left production.

## 5.1.8 — 2026-11-19
- Proof box: "Multiple addresses" (was "Several"), with "One email to everyone" listed first.
- Unclaimed orders: instead of the red line in the proof box, pressing Upload and send (or Email link again) opens a window: "Nobody has this order claimed" with "Go back and claim" or "Continue without claiming".
- Staff notification emails: "Link to proof portal:" replaces "Customer page:".

## 5.1.7 — 2026-11-19
- Proofs: approval and change-request emails go only to whoever has the order claimed. If nobody has it claimed, no email is sent (the Item Request address and admin email are no longer used as a fallback). The Proof column and order log still update either way.
- The proof box in the order preview warns when nobody has the order claimed.
- Proof page footer leaves out the "or email us at" part when nobody has the order claimed.

## 5.1.6 — 2026-11-19
- Proofs: the customer's IP address is no longer saved when they approve or request changes (and IPs saved before are cleared on update). The approval line in the order note now just shows the typed name.
- Proof page: content is 80% of the window width on screens wider than 1000 px (full width on smaller screens).
- Proof page: scrolling inside the proof viewer now carries on to the page once you reach the bottom (or top) of the proof.

## 5.1.5 — 2026-11-19
- Fix: after a plugin update, an Orders board or Log tab that was already open kept running the old script, so the new proof controls didn't work (Send did nothing, the separate/together choice never appeared, the box looked unstyled). Open pages now notice the update: a bar asks you to reload, and the order preview shows a "Reload now" notice above the proof box.

## 5.1.4 — 2026-11-19
- Proof email: "...approve the proof or request changes."

## 5.1.3 — 2026-11-19
- Proof page: approve label reads "Enter your name and click 'Approve proof' button to accept the proof as shown". The Request changes box now has the heading "Request changes" and the $5 additional-proof revision note in normal text; both boxes use the same spacing between field and button.
- Proof page footer: "Questions? Call A&E Trophy at 919-553-1711 or email us at" plus the email of whoever has the order claimed (fallback address when unclaimed).

## 5.1.2 — 2026-11-19
- Order preview popup is wider (1040 px, was 720) and a bit taller.
- Proof page: removed the "I have reviewed this proof" checkbox; the label now reads "Enter your name and click Approve proof to accept the proof as shown and proceed".
- When a customer approves a proof, the person who has the order claimed (or the fallback address) now gets an email, in addition to the Proof column turning Approved.

## 5.1.1 — 2026-11-19
- Proofs (staff popup): removed the checkbox beside the email field, which now reads "Send to"; the button is "Upload and send proof" (or "Upload and send revised proof") and always emails. With several addresses, "One email to everyone" is now the default.
- Proof email: always greets with "Hello,"; new wording asks the customer to check names, spelling, dates and numbers and says approval prints exactly as shown, then a separate paragraph about opening the review page.
- Proof page: new approval wording; "Enter your name" replaces "Your full name"; removed "Just send a note" (Request changes remains).

## 5.1.0 — 2026-11-19
- Proofs: send the link to several people. Type addresses separated by commas in "Email the link to" (up to 10). Once more than one is typed, choose "Separate email to each" (default) or "One email to everyone". Works for uploads and "Email link again". The email greets the customer by first name only when it goes to the billing address alone; otherwise it says "Hello,". The order log lists who it went to and how.
- Proof page: uses the full width of the screen. The viewer is as tall as the window; approve and change-request boxes sit side by side on wide screens.
- Proof page zoom: new Fit width (default), Whole page and Full screen buttons; double-click or double-tap to zoom in on a spot (again to go back); click and drag to move around when zoomed in; keys + / - / 0; the page on screen is sharpened first.

## 5.0.1 — 2026-11-19
- Proofs: the "Email the link to" field is now an editable address, pre-filled with the customer's billing email. Change it before Upload/Send (or Email link again) to send to someone else; it does not change the order's billing email. Invalid addresses are rejected before anything is uploaded.
- Proof page: zoom with Ctrl (or Cmd) + mouse wheel, trackpad pinch, two-finger pinch on phones, or the +/- buttons (50%-400%). Plain scrolling still scrolls the proof.
- Proof page: wider viewer by default.

## 5.0.0 — 2026-11-19
- New: Customer proof portal. In the order preview, a new Customer proof box lets you upload a proof (PDF, JPG or PNG, up to 25 MB), add an optional message, and email the customer a link. Each upload is a numbered version.
- The customer opens aetrophy.com/proof/ followed by a long private key (no login), sees the proof in a viewer with zoom, and can approve it (typed name and a confirmation box), request changes, or just send a note. Older versions stay viewable.
- Approving turns the Proof column to Approved and writes the Log and a private order note (with the typed name and IP address). Requesting changes or sending a note adds a private order note and a Log line and emails whoever has the order claimed (the Item Request reminder address if nobody has it).
- Proof files are stored in the private A&E Proofs Google shared drive and are served through the site, so no Drive link is ever shown. The proof emails use the same WooCommerce header and footer as the other store emails.
- PDF.js (Apache-2.0) is bundled in the plugin so the viewer loads nothing from other websites.

## 4.7.1 — 2026-11-19
- Google Drive: files are now moved to the shared drive's trash instead of being permanently deleted (a Content manager isn't allowed to permanently delete in a shared drive, which made the test's last step fail).

## 4.7.0 — 2026-11-19
- New: Google Drive connection for the upcoming customer proof portal. The plugin signs in as a Google service account using a key file kept outside the public web folder (never in the database), and can add, read and delete files in the "A&E Proofs" shared drive. Settings > Google Drive shows the key status and has a Test connection button.

## 4.6.5 — 2026-11-18
- Fixed: the message is copied to the clipboard again when the customer email is clicked (the Gmail window was opening first and blocking the copy).

## 4.6.4 — 2026-11-18
- Customer email: the address is now a normal mailto link, so right-click gives Copy email address. Clicking it still opens the pre-filled Gmail email in a new tab (and copies the message on the Production view). Ctrl/Cmd-click opens your default mail app.

## 4.6.3 — 2026-11-17
- Board: polls now skip the full redraw when nothing has changed (the server checks an order and settings version), which cuts the work each open tab does every refresh.
- Claim lock: each lock has an owner token, so a slow claim can no longer have its lock released by another request. A stale lock is taken over only if nobody else took it first.
- Bulk print: the temporary list of orders is removed a few minutes after it is created, instead of staying in the database.
- Empty Trash: an order that can't be removed is skipped and the run stops when it makes no progress, instead of retrying the same batch until the time limit.
- Removed unused code: the unused refresh constant, the window size memory that never ran, a redundant line in the Log filter, and the unclaimed count the board wrote into the menu.

## 4.6.2 — 2026-11-17
- Fixed: the Item Request count next to the menu item could show the number of unclaimed orders (for example 83) after the order board refreshed. The board now leaves that count alone.

## 4.6.1 — 2026-11-16
- Order preview: "Order Date" is now "Order Creation Date" and shows the date only (no time).

## 4.6.0 — 2026-11-16
- Order preview: added the Order Date (date and time the order was created). Left box: Order Date, then Order Due Date. Right box: Shipping Method, then Net 30.

## 4.5.3 — 2026-11-16
- Log, email pop-up: it now looks for emails sent from 15 seconds before to 1 minute after the logged change (was 30 seconds before to 10 minutes after), so unrelated later emails about the same order no longer show up.

## 4.5.2 — 2026-11-16
- Log, email pop-up: emails with the subject "NEW ONLINE ORDER SUBMITTED" (the shop's own new-order notice) are no longer shown.

## 4.5.1 — 2026-11-16
- Log, email pop-up (eye in the Details column): drag the title bar to move it and the bottom-right corner to resize it, like the order preview. The email grows with the window. Nothing is remembered: it always opens centred at the normal size.

## 4.5.0 — 2026-11-16
- Order preview pop-up (Orders board and Log): drag its title bar to move it and drag the bottom-right corner to resize it, like the Log and Info windows. It doesn't remember either: every preview opens centred at the normal size. On phones it stays full width as before.

## 4.4.3 — 2026-11-15
- Code clean-up after a full review: removed leftovers from features taken out earlier (the old "Worked by" column on WooCommerce > Orders, the sidebar count bubble and its cached count, and a one-off clean-up of old Tidio panel sizes). No change to how anything works.

## 4.4.2 — 2026-11-15
- Log: "Invoice printed" now records every invoice print, not just the bulk action: the printer button on the board, bulk Print invoice, and the invoice plugin's own print buttons on the WooCommerce Orders pages. Each order is logged once per print.

## 4.4.1 — 2026-11-15
- View details, FAQ tab: replaced the Gmail signature question with "How do I fill an email with my message…", and replaced the Tidio and email-text questions with one about taking over claimed orders.

## 4.4.0 — 2026-11-15
- Plugins page: the "Changelog" link is now "View details", like other plugins. It opens WordPress's details pop-up with Description, FAQ and Changelog tabs. People who can't install plugins still get the plain Changelog page.

## 4.3.1 — 2026-11-15
- Log: the Order column now looks like the Orders board's (order number plus the eye button, without the date). The eye opens the order preview.

## 4.3.0 — 2026-11-15
- Log: clicking an order number now opens the same order preview pop-up as the Orders board, including the Change email / Change phone buttons, the Edit and Duplicate buttons, and the email-copy behaviour (which follows your Production/Admin setting). Ctrl/Cmd-click (or middle-click) still opens the order itself in a new tab.
- Behind the scenes the preview code and styles are now shared by the board and the Log, so they stay identical.

## 4.2.3 — 2026-11-15
- Invoice email: the "Save as PDF" button is now centred instead of left-aligned.

## 4.2.2 — 2026-11-15
- Log eye button fix: it now recognises how A&E's emails name the order ("Invoice: 62418", "Invoice #62489", "Order: 62489"). Before, it only looked for "Order #…", so almost every lookup came back with "No email was found".

## 4.2.1 — 2026-11-15
- Log: "Order created" entries now have the eye button too, showing the email(s) sent for that order within a few minutes of its creation (for example the new-order or order-received email). If none was sent in that window, the pop-up says so.

## 4.2.0 — 2026-11-15
- Log: orders placed on the website (classic and block checkout) are now logged as "Order created" too, with "Customer" in the Who column and "Placed on the website" in Details. Phone Orders entries are unchanged.

## 4.1.0 — 2026-11-15
- Log: orders created with Phone Orders for WooCommerce are now logged as "Order created", showing who made it (the staff member, not the customer) and the status it started in. Orders placed on the website and edits to existing orders are not included. Only orders created after this update appear; earlier ones are not added.

## 4.0.0 — 2026-11-15
- Log: printing an invoice from the Orders board (bulk Print invoice) is now logged as "Invoice printed", one line per order. It records that the print page was opened, not that a printer produced paper.
- Log: the Order # field no longer has the up/down arrow, accepts digits only, and filters the list as you type (no need to press Filter or reload).
- Log: new eye button in the Details column of status changes, bulk status changes and email entries. It opens a pop-up (same look as the order preview) showing the email WP Mail Logging recorded for that order within a few minutes of the change, including who it went to and when. If several emails went out, each has its own tab. If none is found, the pop-up says so.

## 3.50.0 — 2026-11-13
- Customer email on the Production view: Gmail opens in a new tab with the address and subject filled in (so your Gmail signature stays), and the message text from Settings is copied to your clipboard when you click, with a "Message copied" notice. Paste it at the top of the email. The Admin view opens a blank Gmail window.
- Removed the "Opens in" setting; it is always Gmail in a new tab.

## 3.49.1 — 2026-11-13
- Customer email link now opens a Gmail compose window in a new tab (Settings, Customer email, "Opens in", can switch it back to your computer's mail app). Gmail adds your own signature under the pre-filled message instead of replacing it.
- Fixed the doubled line breaks between paragraphs in the pre-filled message.

## 3.49.0 — 2026-11-13
- Clicking a customer's email on the Production view now pre-fills the message body as well as the subject. Settings has a new "Customer email (Production view)" section where you can edit both. Placeholders: {order}, {first_name}, {name}. The Admin view still opens a blank email. If you've never saved settings, the starter message is a short "here is the proof for order #…" note, so edit it to taste.

## 3.48.4 — 2026-11-13
- Tidio panel no longer remembers its size. It always opens at 80% of the window height, and you can still drag the bottom-left corner to resize it for the current visit; a new visit goes back to the standard size.

## 3.48.3 — 2026-11-13
- Tidio panel size is remembered only when it's a sensible size (at least 400px tall). Any smaller saved size, from earlier versions or an accidental small drag, is discarded and the panel opens at 80% of the window again.

## 3.48.2 — 2026-11-13
- Tidio panel height fix: it now sets its own height to 80% of the window every time it opens (unless you resized it by hand), and ignores any old saved size, which could have been left tiny.

## 3.48.1 — 2026-11-13
- Tidio panel opens taller by default: 80% of the screen height (it still never runs off the bottom of the screen). A size you've already set by dragging is kept.

## 3.48.0 — 2026-11-13
- Tidio button moved to the top right of the Orders board, next to the Production/Admin toggle. Settings, General has a new "Who sees the Tidio button" list (everyone until you save it).
- The Tidio panel opens from the top right and can be resized by dragging its bottom-left corner; the size is remembered on that device.

## 3.47.0 — 2026-11-13
- Tidio on the Orders board: bigger button and a much larger panel so the whole Tidio dashboard fits. Removed the separate Tidio page from the A&E Trophy menu (the panel on the board replaces it; the dashboard address is still set under Settings, General).

## 3.46.3 — 2026-11-13
- Tidio on the Orders board: Tidio now starts itself (hidden) on your first click, tap or key press on the board instead of the instant the page loads, because browsers mute sound from a page that hasn't been clicked yet. The button is amber until then and green once running. You no longer need to press the Tidio button and close it to get the notification sounds.

## 3.46.2 — 2026-11-13
- Orders board Tidio button is back to opening the small Tidio panel (log in there, tuck it away with the x and it keeps running while you stay on the board).

## 3.46.1 — 2026-11-13
- The Tidio button on the Orders board now just takes you to the Tidio page (A&E Trophy > Tidio) instead of opening a small panel. The background panel is gone.

## 3.46.0 — 2026-11-13
- Orders board: new "Tidio" button at the bottom right. Press it, log in to Tidio in the little panel, then press the x to tuck the panel away. Tidio keeps running in the background while you stay on the board (the button turns green), and starts itself again, hidden, whenever the board loads on that device. "Stop" in the panel turns it off on that device. Going to another WordPress page (Inventory, Settings…) still closes it until you are back on the board.

## 3.45.1 — 2026-11-13
- Tidio page: removed the note about the page possibly staying blank.

## 3.45.0 — 2026-11-13
- New "Tidio" page under A&E Trophy (below Inventory) that tries to show your Tidio chat dashboard inside the site, with an "Open in a new tab" button for if Tidio refuses to be embedded. The dashboard address is editable under Settings, General.

## 3.44.0 — 2026-11-13
- Preview pop-up: clicking the customer's email pre-fills the subject ("Proof for Order #12345") only when you opened the preview from the Production view. From the Admin view the subject is left blank.

## 3.43.2 — 2026-11-13
- Bulk "Print invoice" opens the invoices straight away, with no pop-up. The print link was being HTML-escaped ("&amp;"), so the Print Invoices plugin didn't recognise it and showed the orders page instead. Fixed.

## 3.43.1 — 2026-11-13
- Bulk "Print invoice" now works like the WooCommerce orders page: Apply shows a small "Ready to print N invoices" pop-up with a Print button, and that button opens the print tab. (Opening the tab straight from Apply was being blocked by the browser.) The drop-down now says "Print invoice".

## 3.43.0 — 2026-11-13
- Admin view: new "Print invoices" option in the bulk actions drop-down. Check the orders, choose it and press Apply to open one print page with all their invoices (same as the Print Invoices plugin's own bulk print). Up to 100 orders at a time.

## 3.42.1 — 2026-11-13
- Change phone pop-up: the box now uses the normal keyboard instead of the phone-number keypad, because the number keypad on iPhones has no space key. Spaces were already accepted by the save; the keypad was the problem.

## 3.42.0 — 2026-11-13
- Production: new black "All Claimed" button at the far left of the name filters (shows every claimed order, with a count), and a small "clear" link after the last name that appears while a filter is on and removes it.

## 3.41.0 — 2026-11-13
- Settings page is now split into tabs (General, Statuses, Display, Columns, People, Reminders) instead of one long page. One "Save settings" button still saves every tab, and the page reopens on the tab you were on. Section numbers were dropped since the tabs organize them.

## 3.40.0 — 2026-11-13
- Preview pop-up: clicking the customer's email address opens a new email with the subject already filled in as "Proof for Order #12345".

## 3.39.0 — 2026-11-12
- Inventory: with the mouse over the spreadsheet, the scroll wheel now scrolls the sheet instead of the whole page. The page scrolls normally again as soon as the mouse leaves the sheet.

## 3.38.2 — 2026-11-12
- Item Request page: the black message bubble at the bottom no longer stays on screen when empty; it only appears briefly and then disappears.

## 3.38.1 — 2026-11-12
- If a search carried over from Admin matches nothing in Production, it now clears itself after about 10 seconds, same as after a status change.

## 3.38.0 — 2026-11-12
- Whatever is typed in the search bar now carries over when you switch between Production and Admin.

## 3.37.3 — 2026-11-12
- Code audit. Security: Item Request edit fields now escape quotes so odd characters in an item name can't break the form. The settings save now checks its security token first. No other problems found: every action checks login, permission and token, and all database queries are prepared.

## 3.37.2 — 2026-11-12
- Proof buttons now also add a private order note ("Proof marked as sent by NAME.", "Proof marked as approved by NAME.", "Proof status cleared by NAME (was sent).") so it shows in the Private notes log.

## 3.37.1 — 2026-11-12
- Proof pop-up message no longer ends with a period.

## 3.37.0 — 2026-11-12
- Settings: "Columns per person" is now two sections — one for the Production view and one for the Admin view — so each person can have different columns in each. Everyone's existing choices carry over to both views until you change them.

## 3.36.2 — 2026-11-12
- Creator column narrowed to match the Working column; Log, Info and Edit columns narrowed and made the same width as each other (desktop layout).

## 3.36.1 — 2026-11-12
- Proof column: the Sent button is now a paper plane icon.

## 3.36.0 — 2026-11-12
- New **Proof** column (right of Creator) with two buttons: Sent (envelope) and Approved (check). Sent highlights the whole row orange, Approved highlights it green; press the same button again to clear it. Pressing the other one switches over. Changes are logged. The column can be hidden per view in Settings like the others.

## 3.35.0 — 2026-11-12
- New setting (Settings > Claimed rows): turn the full-row color tint on claimed orders on or off. On by default. When off, the claimer's initials and the colored left edge still show; only the row background stays plain.

## 3.34.2 — 2026-11-12
- Reminder email wording: "The daily ordering cutoff time has passed and these items are still on the Item Request list".

## 3.34.1 — 2026-11-12
- Fixed the Test button in Settings > Item Request reminder (it was showing as plain text next to the email field).
- Item Request banner now just says "Daily ordering cutoff is 3:30 PM" and is a little larger.

## 3.34.0 — 2026-11-12
- Item Request > History: check boxes on every row (plus select-all for the page) and a "Delete selected" bar to permanently remove items from the history, with a confirmation. Open items on the List are never touched.

## 3.33.1 — 2026-11-12
- Settings > Item Request reminder: new Test button next to the email field. Sends the reminder right now to the address typed in the field (no need to save first), marked [TEST]; if the list is empty it sends a sample note instead.

## 3.33.0 — 2026-11-12
- Item Request: banner at the top — "Daily ordering cutoff is 3:30 PM".
- New: every weekday at 3:45 PM (site time), if anything is still outstanding on the Item Request list, an email listing the items is sent (default fig@aetrophy.com). Skipped on weekends and when the list is empty.
- Settings > Item Request reminder: editable email address for it (blank = off).

## 3.32.2 — 2026-11-12
- Removed the auto-clear-search behavior from the Admin view. It now applies to the Production view only (10 seconds).

## 3.32.1 — 2026-11-12
- The "clear the search when a status change leaves nothing showing" behavior now applies to both Production and Admin (including bulk status changes in Admin), and waits 10 seconds instead of 5.

## 3.32.0 — 2026-11-12
- Production view: if you search, then change a status that moves that order out of the queue and nothing is left showing, the search box clears itself after about 5 seconds and the full queue comes back. (Typing something new in that time cancels it.)

## 3.31.5 — 2026-11-12
- Sort also resets when you toggle between Production and Admin: Production always returns to Due (soonest first) and Admin to Order # (newest first).

## 3.31.4 — 2026-11-12
- Column sort is no longer remembered between visits: Admin always opens sorted by Order # (newest first) and Production by Due (soonest first). You can still re-sort while you're on the page, and switching between Production and Admin keeps each one's sort for that visit.

## 3.31.3 — 2026-11-12
- Status tabs: centered across the page (including when they wrap onto more than one row).

## 3.31.2 — 2026-11-12
- Order column narrowed a little more.

## 3.31.1 — 2026-11-12
- Order column made slightly narrower.

## 3.31.0 — 2026-11-12
- New setting (Settings > Column lines): show thin vertical lines between the columns on the board. Off by default; desktop layout only.

## 3.30.3 — 2026-11-12
- Claim column: contents and header are centered, and the no-button placeholder is now the same dash as the Working column.

## 3.30.2 — 2026-11-12
- Claim column shows a hyphen when an order has no claim button (orders no longer in production).

## 3.30.1 — 2026-11-12
- The Claim / Take over column now has a "Claim" header.

## 3.30.0 — 2026-11-11
- Phone home screen app: the board can be added to an iPhone (Safari > Share > Add to Home Screen) or Android (Chrome > Install app) as "A&E Trophy", opening full screen with your logo as the icon.
  - New app manifest + iPhone/Android meta tags on the plugin's pages.
  - Settings > Home screen app (phones): icon image URL (defaults to your round logo; blank = site icon).
- Rollback point if needed: 3.29.2 (the build just before this).

## 3.29.2 — 2026-11-11
- Pager: removed the Go button (type a page number and press Enter) and added the word "Page" before the field, so it reads "Page [ 3 ] of 12".

## 3.29.1 — 2026-11-11
- Settings > Order number click: choose what clicking an order number does — open the order page in a new tab (default), or open the preview pop-up like the eye icon. Replaces the on/off link setting from 3.28.0. With the preview option, Ctrl/Cmd-click still opens the order page in a new tab.

## 3.29.0 — 2026-11-11
- Order preview pop-up: new **Duplicate order** button at the bottom left (left of Edit order). Opens Phone Orders with a copy of the order, same as the Duplicate order button on the WooCommerce order page. Shown for every status.

## 3.28.0 — 2026-11-11
- New setting (Settings > Order number link): turn the order number's link to the order page on or off. On by default.

## 3.27.1 — 2026-11-11
- Orders that are no longer in production (showing the dash) no longer show Claim / Release / Take over buttons.

## 3.27.0 — 2026-11-11
- Awaiting Shipment - Paid is no longer a production status (treated like Awaiting Shipment - Unpaid). It's removed from the Production board list once; you can re-check it in Settings if you ever want it back.
- Working column: orders that are not in a production status now show a dash instead of the worker's icon / "Open".

## 3.26.5 — 2026-11-11
- Status tabs: Draft and Trash are both hidden when they have no orders.

## 3.26.4 — 2026-11-11
- Locked edit button: just a greyed-out pencil (no X or slash); tooltip "Paid orders can't be edited".

## 3.26.3 — 2026-11-11
- Locked edit button: greyed pencil now has a red X instead of a slash; tooltip reads "Paid orders can't be edited".

## 3.26.2 — 2026-11-11
- Edit column: orders that can't be edited (paid) now show a greyed-out pencil with a red slash instead of a dash.

## 3.26.1 — 2026-11-11
- Inventory > Manage sheets: drag handle on the left of each row to reorder the sheet tabs. Save sheets to keep the new order.

## 3.26.0 — 2026-11-11
- New page: **Inventory** (under Item Request) — your Google Sheets inventory spreadsheets embedded right in wp-admin, one tab per sheet, fully viewable and editable without leaving the page.
  - "Manage sheets" (managers only): paste each sheet's normal /edit link and give it a name; add or remove sheets any time.
  - "Open in Google Sheets" button for the current tab; the page remembers which tab you had open.

## 3.25.0 — 2026-11-11
- Admin status tabs restyled as rounded buttons with each status's color dot and a count badge. Hover highlights; the selected one stays solid blue (Trash: red).
- Long status names shortened on the tabs: "Awaiting Fulfillment - Unpaid" → "AF-Unpaid", "Awaiting Shipment - Paid" → "AS-Paid", etc. Hover a tab to see the full name.

## 3.24.1 — 2026-11-11
- Change phone: a shipping phone is now only updated when it was the same number as the old billing phone (on each order and on the customer's account). Different shipping phones are left alone.

## 3.24.0 — 2026-11-11
- Order preview: "Change" button next to the billing phone (matches the email one). Updates the billing and shipping phone on this order and the customer's other orders (open only, or all), plus the billing/shipping phone on the customer's account. Guest orders are matched by email. Order notes and the Log record the change.

## 3.23.1 — 2026-11-11
- Refresh button now also clears the search box and any selected worker-name filter.

## 3.23.0 — 2026-11-11
- Orders page: new Refresh button at the top. Buttons are now in this order: Go to WooCommerce Orders, Create Order, Refresh.

## 3.22.3 — 2026-11-11
- Removed the "Worked by" column from WooCommerce > Orders. (Worked by is still available in the queue.)

## 3.22.2 — 2026-11-11
- Working column is narrower: claim time now shows as "35m ago" / "2h ago" / "3d ago" (hover for the full wording), with tighter padding.

## 3.22.1 — 2026-11-11
- Item Request: the number of open items now shows as a red bubble next to "Item Request" in the left menu (updates live), instead of on the List tab.

## 3.22.0 — 2026-11-11
- New page: **Item Request** (second in the A&E Trophy menu) — a shared list of parts and materials that need to be ordered.
  - Add an item with optional quantity, order # (links to the order), note, and an Urgent flag. Urgent items stay at the top in red.
  - Check an item off when it has been ordered, or × to remove it without ordering. Both have Undo.
  - Pencil to edit an item in place.
  - Warns if the same item is already on the list.
  - History tab: everything ordered or removed, newest first, with who/when, search, and "Put back on list".
  - The list stays in sync between computers (refreshes every 20 seconds).

## 3.21.1 — 2026-11-11
- Admin menu icon is now a trophy.

## 3.21.0 — 2026-11-11
- Plugin renamed to "A&E Trophy". Admin menu is now "A&E Trophy", and its "Queue" item is now "Orders". (Folder, settings and data unchanged.)

## 3.20.1 — 2026-11-11
- Invoice email: the PDF link is now a "Save as PDF" button.

## 3.20.0 — 2026-11-11
- Invoice email: "View or save a PDF copy of your invoice" link at the bottom, on paid and unpaid orders. It opens the invoice (no login needed — the link carries the order's private key) with a "Save as PDF / Print" button. Viewing it does not mark the invoice as printed.
- Invoice email: hid Print Invoices/Packing Lists' own "View your invoice." button, which only worked for customers who were logged in.

## 3.19.0 — 2026-11-11
- Send email window: new "Send to" field, pre-filled with the customer's billing email. Change it to send that one email to a different address (or several, separated by commas). The address is not saved to the order; the order note and Log record where it went.
- Send email window: removed the "It goes to the customer's billing email" line.

## 3.18.1 — 2026-11-11
- Fix: payment links no longer stop at WooCommerce's "verify the email address associated with the order" page. A valid link goes straight to the payment form.

## 3.18.0 — 2026-11-11
- Fix: customer payment links (/checkout/order-pay/ID/?pay_for_order=true&key=…) asked logged-out customers to log in. Anyone with a valid link can now pay an unpaid order without logging in — and without being signed in to the customer's account.
- Invoice email now uses that plain payment link (no auto-login parameter).

## 3.17.2 — 2026-11-11
- Invoice email subject is now "A&E Trophy Invoice #12345" (no date).
- Removed the "If you have any questions…" line below the billing address.

## 3.17.1 — 2026-11-11
- Invoice email: new friendly intro ("Thank you for choosing A&E Trophy! Here is your invoice…") that no longer reads like the order was just created. Paid orders get a "paid in full, for your records" version with no pay link.
- Invoice email: payment line now matches the status emails ("You can pay in-store, by phone, or here online.") using the same no-login pay link (…&wpo_pay_order=ID).
- Invoice email: removed the "[Order #…] (date)" line above the product table.

## 3.17.0 — 2026-11-11
- Print Invoices/Packing Lists invoice email restyled to use the standard WooCommerce email design (same header, logo, colors and footer as the status emails). Applies to PIP's own "Email invoice" quick action and automatic sends too.
- Order Queue email button: choose "Invoice" or the current status email before sending.

## 3.16.1 — 2026-11-11
- Fix: Log/Info (and other small) windows occasionally jumped to the top-left of the page when the board refreshed while they were loading.

## 3.16.0 — 2026-11-11
- Info window: pencil at the bottom left to edit the customer provided note in place (order note + Log entry recorded).

## 3.15.0 — 2026-11-11
- Settings: "Columns per view" — choose which columns show in Production and in Admin.
- Worked by column now available in both views (hide it per view in Settings).

## 3.14.13 — 2026-11-11
- Removed the open-order count bubble next to Order Queue in the admin sidebar.

## 3.14.12 — 2026-11-11
- Admin view: checkbox column (header and rows) centered.

## 3.14.11 — 2026-11-10
- Phones: "Updated" time hidden from the header area.

## 3.14.10 — 2026-11-10
- Order preview: button text capitalized consistently ("Edit order", "Open order").

## 3.14.9 — 2026-11-10
- Order preview: Edit Order button styled to match Open order.

## 3.14.8 — 2026-11-10
- Order preview: "Edit Order" button shown on unpaid orders only again (reverts the always-shown change in 3.14.7; keeps the new label and no icon).

## 3.14.7 — 2026-11-10
- Order preview: "Edit Order" button (no icon) always shown at the bottom left, including on paid orders.

## 3.14.6 — 2026-11-10
- Order preview: Edit button moved to the bottom left (with pencil icon), on computers and phones.

## 3.14.5 — 2026-11-10
- Removed the phone-only Close button from the bottom of the order preview (the × stays reachable).

## 3.14.4 — 2026-11-10
- Phones: order preview fits below the browser's top bar so the × is reachable; added a Close button at the bottom.

## 3.14.3 — 2026-11-10
- Worked by column contents centered (Creator was already centered).

## 3.14.2 — 2026-11-10
- Working column slightly narrower.

## 3.14.1 — 2026-11-10
- Order column slightly wider.

## 3.14.0 — 2026-11-10
- Order column: creation time shown as "X minutes ago" (first hour), "X hours ago" (up to 24 hours), then the date. Hover for the exact date and time.

## 3.13.1 — 2026-11-10
- Removed the "Order Queue" heading from the top left of the board.

## 3.13.0 — 2026-11-10
- Added this changelog, linked from the plugin's row on the Plugins page.

## 3.12.10 — 2026-11-10
- Status column: title and status buttons centered.

## 3.12.9 — 2026-11-10
- Due column: dates centered (computers).

## 3.12.8 — 2026-11-10
- Order column: contents centered (computers; phones stay left-aligned).

## 3.12.7 — 2026-11-10
- Working column title centered.

## 3.12.6 — 2026-11-10
- Working column contents centered.

## 3.12.5 — 2026-11-10
- Hovering initials shows just the person's name (removed "working on it now").

## 3.12.4 — 2026-11-10
- Customer, Status, Items (and Working) titles left-aligned; others centered.

## 3.12.3 — 2026-11-10
- Column titles centered.
- Claim buttons moved to the far-left column; claimed-row color stripe moved with them.

## 3.12.2 — 2026-11-10
- Invoice column: printed ✓ / not printed ✗ moved to the right of the print and email buttons.

## 3.12.1 — 2026-11-10
- Subtle highlight on the row under the mouse (computers only).

## 3.12.0 — 2026-11-10
- All confirmation windows now share one design: title + ×, message, Cancel / action button, "Working…" → green ✓.
- Take over now uses the plugin's own confirmation instead of the browser pop-up.
- Destructive actions (Move to Trash, Delete permanently, Empty Trash) have red buttons.
- Confirmations no longer close when clicking outside them.
- Email correction button renamed to "Change email".

## 3.11.3 — 2026-11-10
- Order Queue menu moved just above WooCommerce in the admin sidebar.

## 3.11.2 — 2026-11-10
- Email correction: removed the username line from the confirmation message.

## 3.11.1 — 2026-11-10
- Order page box renamed to "Email correction".

## 3.11.0 — 2026-11-10
- Email correction: choose "Open orders only" (default) or "All orders, past and present".

## 3.10.1 — 2026-11-10
- Email correction updates all of the customer's orders; guest orders matched by the old email.

## 3.10.0 — 2026-11-10
- "Change email" box added to the WooCommerce order page (reloads the page afterwards).

## 3.9.0 — 2026-11-10
- Email correction from the order preview: updates order billing email, account email, WooCommerce billing email, username, and nickname/display name (when based on the old email). Checks for duplicates and staff accounts; no "email changed" notice sent to the wrong address.

## 3.8.6 — 2026-11-10
- Order preview restyled to match the Log and Info windows (red-hover ×, small-caps headings, grey detail panels). No longer closes when clicking outside.

## 3.8.5 — 2026-11-10
- Log window no longer remembers its size.

## 3.8.4 — 2026-11-10
- Log and Info windows stay open until × or Esc; the board keeps refreshing while they're open.

## 3.8.3 — 2026-11-10
- × close button on the Log and Info windows.

## 3.8.2 — 2026-11-10
- Fix: pop-ups closing while scrolling on phones.

## 3.8.1 — 2026-11-10
- Phone layout: removed large gap under the counts; header buttons side by side; removed table frame around cards.

## 3.8.0 — 2026-11-10
- Phone layout: each order shown as a card (computers unchanged).
- "Add to Home Screen" name and icon.
- Fix: claimed-row color stripe was hidden in Production since 2.0.

## 3.7.0 — 2026-11-10
- Red "End of week" line after the last order due on or before this Friday (when sorted by due date).

## 3.6.2 — 2026-11-10
- Info window no longer remembers its size.

## 3.6.1 — 2026-11-10
- Due-date window simplified (removed Clear date button and help text).

## 3.6.0 — 2026-11-10
- Add a private note from the Log window.
- Click a due date to change it (saves to Order Due Date).
- Settings: refresh speed; default view per person.

## 3.5.1 — 2026-11-10
- Removed "My color" picker from the board (colors set in Settings); Updated time moved next to the search box.

## 3.5.0 — 2026-11-10
- Empty Trash button (Admin view, Trash tab).

## 3.4.0 — 2026-11-10
- Bulk action "Delete permanently" in the Trash tab.

## 3.3.0 — 2026-11-10
- Settings: choose which columns each person sees.

## 3.2.0 — 2026-11-10
- Admin view: page selector also at the bottom; page number box with a Go button.

## 3.1.3 — 2026-11-10
- Loading spinner in the search box (Admin view).

## 3.1.2 — 2026-11-10
- Log window can be moved and resized.

## 3.1.1 — 2026-11-10
- Info window can be moved and resized.
- Reverted 3.1.0's move/resize of the order preview.

## 3.1.0 — 2026-11-10
- Order preview could be moved and resized (reverted in 3.1.1).

## 3.0.0 — 2026-11-10
- Settings page: Production queue statuses, "sort by Due" active statuses, staff colors, claim reminder text/on-off, log cleanup, due-date warning window and colors, Admin orders per page.

## 2.9.0 — 2026-11-10
- Order Queue sub-menu: Queue, Log, Settings.
- Activity log of everything done from the board (status changes, claims, releases, emails, Trash actions).

## 2.8.2 — 2026-11-10
- Admin view: Draft tab.

## 2.8.1 — 2026-11-10
- Admin view: Completed tab always shown; tab counts use the same query as the list.

## 2.8.0 — 2026-11-10
- Code review: "stopped updating" bar when the login session expires; WooCommerce HPOS compatibility declared; lighter menu count; queue limit raised to 1,000; due-sort limit 600; safer settings JSON.

## 2.7.0 — 2026-11-10
- Admin view: sorting by Due or Order works across all pages; "All" + Due sort limited to active statuses.

## 2.6.2 — 2026-11-10
- Fix: a remembered name filter could hide orders in the Admin view.

## 2.6.1 — 2026-11-10
- "Working on" column renamed "Working".

## 2.6.0 — 2026-11-10
- Admin view: "Worked by" column (full claim history as initials).

## 2.5.0 — 2026-11-10
- Status pop-up uses the "Next Statuses" set in Order Status Manager.

## 2.4.3 — 2026-11-10
- Status pop-up options colored with their status colors.

## 2.4.2 — 2026-11-10
- Status pop-up shows "Saving…" immediately when clicked.

## 2.4.1 — 2026-11-10
- Search box clear (×) button that works in all browsers.

## 2.4.0 — 2026-11-10
- Admin view: Trash tab and Restore bulk action; bulk action names shortened.

## 2.3.0 — 2026-11-10
- Bulk action "Move to Trash".

## 2.2.4 — 2026-11-10
- Invoice not printed shown as a red ✗.

## 2.2.3 — 2026-11-10
- Admin view: worker name buttons hidden.

## 2.2.2 — 2026-11-10
- Admin view defaults to order number, newest first.

## 2.2.1 — 2026-11-10
- "Inv" column renamed "Invoice".

## 2.2.0 — 2026-11-10
- Invoice column shows whether the invoice has been printed.

## 2.1.1 — 2026-11-10
- Customer names bold.

## 2.1.0 — 2026-11-10
- Status buttons use Order Status Manager colors.

## 2.0.3 — 2026-11-10
- Edit pencil centered in its button.

## 2.0.2 — 2026-11-10
- "Unclaimed" renamed "Open".

## 2.0.1 — 2026-11-10
- "Working on" column shows initials.

## 2.0.0 — 2026-11-10
- Production / Admin toggle. Admin view: all orders, status tabs with counts, 25 per page, server search, checkboxes, bulk status changes.

## 1.18.0 — 2026-11-10
- "Inv" column: print invoice and send the status email.

## 1.17.0 — 2026-11-10
- 👁 order preview window.

## 1.16.0 — 2026-11-10
- Sortable Order and Due columns.

## 1.15.0 — 2026-11-10
- Edit button pencil only; Creator column.

## 1.14.0 — 2026-11-09
- Yes/No confirmation when releasing.

## 1.13.0 — 2026-11-09
- Reminder pop-up after claiming.

## 1.12.1 — 2026-11-09
- Removed the arrow after status names.

## 1.12.0 — 2026-11-09
- Click someone's name to release their claim.

## 1.11.0 – 1.11.3 — 2026-11-09
- Removed All / Unclaimed / Mine buttons; rearranged the top bar.

## 1.10.0 — 2026-11-09
- Create Order button (Phone Orders).

## 1.9.0 – 1.9.1 — 2026-11-09
- Notes column renamed Log and moved right of Status; Info column for customer notes.

## 1.8.0 – 1.8.1 — 2026-11-09
- Private notes button (own column).

## 1.7.0 – 1.7.2 — 2026-11-09
- Web orders use the "DELIVERY BY?" date (soonest); dates shown as "November 3, 2026"; more next statuses for Processing.

## 1.6.0 — 2026-11-09
- Orders page "Worked by" column: initials and full history.

## 1.5.0 – 1.5.6 — 2026-11-09
- Edit (Phone Orders) column, unpaid orders only; claim columns moved left; links open in new tabs; Go to Order Queue button on the Orders page; claims kept when an order leaves the queue.

## 1.4.0 — 2026-11-09
- Change status from the board; Go to WooCommerce Orders button.

## 1.3.0 — 2026-11-09
- Click a name to show that person's orders.

## 1.2.0 — 2026-11-09
- Search box.

## 1.1.0 — 2026-11-09
- More queue statuses: AF – Unpaid, On hold, Quote, Draft.

## 1.0.0 — 2026-11-09
- First version: shared order queue board, claim / release / take over, color per person, auto-refresh, "Worked on by" column on the Orders page, unclaimed count in the menu.
