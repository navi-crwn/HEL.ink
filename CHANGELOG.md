# Changelog

All notable changes to HEL.ink (the HOP hub and HOP ID) are listed here, written for the people who use it. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) with one addition: every release has a short title, and every item starts with the place it concerns in bold, then says what changed, what that means for you and why. The /changelog page of the site is built from this file by scripts/build-changelog.py (the comment at the top of that script describes the format); nothing on the page is copied from commit or pull request titles.

## [Unreleased]

## [1.8.0] - 2026-12-29 - Safer accounts, your own time zone, and pages that stay up

Your email address, username and password are better protected, and one API key can now work for LinkHop and PixelHop.

### Added

- **Settings, email.** The old address gets a link that stops a change, and that takes the account back for 7 days after it. The link signs everybody out and sends a mail to choose a new password. Until those 7 days are over, nobody else can sign up with the old address.
- **Settings, password.** With a new password you can end your API keys as well. The box shows how many you have. It is ticked when you set a new password from the reset mail, since keys keep working otherwise.
- **For app operators.** LinkHop and BioHop can ask the hub to suspend an account that their abuse scan caught. The hub then ends its sessions and keys and tells every app. Accounts with a role are refused, and HOP_SUSPEND_APPS sets which apps may ask.
- **Account deletion.** If an app cannot be reached when you delete your account, the hub sends the deletion again every day until the app accepts it. It used to give up after about eight hours, sixteen for LinkHop and BioHop, and your data could stay in that app. Suspensions and revoked keys are repeated the same way.
- **Accounts page.** Admins see which apps still have to accept a deletion, a suspension or a revoked key. This includes apps that are switched off or not connected, which were skipped without a word before. The notice stays until the app has accepted; until now, any later message that arrived cleared it.
- **Commands for self-hosters.** php artisan hop:events-retry sends the waiting account changes at once instead of at 04:30. With --forget and the name of an app it drops what waits for that app, for when you removed its data by hand.
- **Settings, API keys: PixelHop.** One key can now work for LinkHop and PixelHop. You choose per app what the key may do, including a scope that can only upload images. Keys you made in PixelHop itself (ph_…) keep working and are still managed there.
- **Settings, API keys: end date.** A key can end after 30 days, 90 days or a year, or have no end date. The list shows the date, and a key that has ended stays in the list, marked, until you revoke it.
- **Settings, API keys: how many.** An account can have 10 keys and make 10 an hour, so a leaked session cannot create an endless supply. The list shows how many you have. If you already have more, they all keep working; you can add one again when you are below 10.
- **Self-hosting: checking keys.** An app with its own database can ask the hub whether a key works (POST /api/hop/tokens/introspect), and the hub tells the apps when a key is revoked. The limits can be set in the .env file. The guide api-keys.md in the docs folder has the details.
- **Forms, every language.** The message under a field you still have to fix is now in your language and calls the field what the page calls it, in sign-up, sign-in, password reset, settings, feedback and the admin pages. These messages were in English in all nine languages. The page numbers under long lists are translated too. Answers of the API stay in English.
- **A file that is too large.** A form with a file larger than the server takes now opens a page in your language that says nothing was sent and what to do. Before, it was a bare English error page.
- **For app operators: restoring an account.** When an admin restores a finding in LinkHop or BioHop, the app can ask the hub to lift the suspension its scan caused, and every app is told. A suspension that an admin decided stays until an admin lifts it. The request is described in self-hosting.md.
- **Settings, Time zone.** The hub now keeps your time zone: it takes the one of your browser when none is saved, and you can pick another in Settings, Account. Sign-ins, activity, API keys and announcements show their dates in it. Before, nothing ever saved a zone, so every date was in UTC. The Privacy page names the zone among what is stored.

### Changed

- **Settings, email.** A new address counts once you open the link we send to it. Until then you sign in and reset your password with the old one, and Google keeps working. Settings shows the address that waits, with buttons to send the link again or drop the change. A typing mistake used to lock people out of their account at once.
- **Settings, username.** You can change your username 3 times in 30 days, and the page says how many changes are left before you save. A name you used for a day or less is free for others right away.
- **Deleted accounts.** The username of a deleted account stays unavailable for 90 days, so nobody can pass for its owner.
- **Sign-up.** The welcome mail comes after you confirm your address. A new account used to get two mails at once, and so did a stranger whose address somebody else typed in.
- **Emails.** One account can make the hub send at most 5 mails an hour and 10 a day to addresses that are not confirmed, and one address gets at most 3 of them a day. The pages say when to try again.
- **Admin activity.** Deleting an account, giving or taking a role, and changes to announcements and apps now leave a line in the admin's activity log, like suspending did. A deleted account is named by its number only.
- **Settings, Export data.** The page says beside each app how its export works. NoteHop has one now: open My notes, unlock your vault and press Export. PayHop has none yet, so your saved payment methods and bills are in none of the files. The same note stands beside Delete account, so you can copy what you need first, and the JSON file lists what it leaves out.
- **Privacy, how long things are kept.** The page gives the real periods for backup copies. It promised that copies are deleted after 14 days; some are kept for up to two and a half years, copies in another place for about a year, and copies made before an update have no end date yet. It also says how long an old email address, a freed username and the name of a deleted link are kept, and it no longer calls the account file a complete archive of every app.
- **Sign-in list, your address stays here.** The hub no longer sends the IP address of a sign-in to outside lookup services. It asked several of them each time, one without encryption. The place now comes from a file on the hub's own server, and without an answer there the list says Unknown. Fewer sign-ins may be marked as proxy than before. The Privacy page says this.
- **Self-hosting: places in the sign-in list.** Put the city and network files in storage/app, or point GEOLITE_CITY_DB and GEOLITE_ASN_DB at the files LinkHop downloads. Outside services are off; each has its own SEND_VISITOR_IP_TO_ line in the .env file, with the same names as in LinkHop, and a key alone no longer switches one on. The Privacy page names every service you switch on.
- **Privacy, your visitors and files.** The page says how LinkHop and FileHop handle visitors and files: what stays in your browser, and which two buttons in FileHop send a file.
- **Help, FAQ, security and terms.** These pages were compared with what the apps do today and corrected, in all nine languages. Among other things they now give the right number of BioHop themes (17) and the right expiry times in NoteHop (10 minutes to 30 days), say which kinds of files PixelHop does not strip of hidden data, name the nine payment formats of PayHop, and no longer promise custom CSS or a rescan of every link each hour.
- **Home page and app pages.** The short descriptions of the apps follow the same check. Only words changed.
- **Welcome mail.** It is short, in the language of your account, and names the apps this hub really runs. It was in English for everybody.
- **README and docs for self-hosters.** They say that every app needs a hub (its installer sets one up or joins yours), which apps share a database, what Imperium adds, and that a hub serves the fonts and tiles itself. The feature list is the same in all nine languages.
- **Status.** When an app has not been checked for five minutes, the page says "not checked" and when the last check was. It went on showing the old result as operational. The launcher, Admin → Apps, the product pages and status.json follow the same rule.
- **Failed background jobs.** Records of failed jobs are deleted after 30 days, because they can hold a visitor's address. They were kept for ever. A deletion that an app has not accepted is never thrown away.
- **Settings, API keys.** What was called a token is now called a key everywhere. A key says in words what it may do, and keys an app made for itself (BioHop makes one to work with LinkHop) are listed apart, with what happens if you revoke them.
- **Settings, API keys: choose what a key may do.** A new key needs at least one permission. Leaving every box empty used to give the key all of them, which was easy to do by accident. Older keys without permissions still work in LinkHop.
- **API limits.** The limit now belongs to your account instead of each key: 60 requests a minute and 600 an hour in each app, of which 30 a minute and 300 an hour may create, change or delete something. It was 100 an hour per key. The API page lists the limits and the headers that tell you what is left.
- **Indonesian, German and Chinese.** All pages, messages and mails now address you the same informal way: "kamu", "du" and "你". Some of them were formal. The Indonesian privacy policy and terms stay formal throughout.
- **Password mail and confirmation mail.** Both are in your language, including the line under the button and the footer. They were in English for everybody. A mail to an address that is not confirmed no longer shows the name somebody typed at sign-up.

### Fixed

- **Settings, Delete account.** When a deletion fails, everything stays as it was, here and in the apps, and you read that on the page while you are still signed in. LinkHop and BioHop were asked to delete before the hub was sure, and other apps could be told of a deletion that was then undone.
- **Account changes in the apps.** An app that could not be reached gets a profile change or a suspension with the account as it is at that moment. An old message could bring back an old name, or lock someone out whose suspension was already lifted. If the server stops right after a deletion, a suspension or a revoked key is saved, the apps still hear of it within about ten minutes; that message could get lost.
- **Google accounts.** The hub remembers that you set a password of your own. It used to forget after 90 days, asked you to set one again and hid the two-factor invitation. Accounts without a password now see how to set one next to every field that asks for it.
- **Two-factor.** Changing your email address and then resetting the password no longer turns two-factor off.
- **Reset password.** Somebody else who sends wrong reset links can no longer stop you from using the right one. The same goes for wrong passwords in an app's own sign-in form.
- **Password checks.** Confirming your password, changing it, turning two-factor on or off, making new recovery codes and deleting the account share one limit of 10 wrong passwords an hour. Some of these pages had no limit.
- **Sign in.** The page says an account is suspended only after the right password. Anybody could find that out with just the email address.
- **Suspended accounts.** Pressing Suspend or Reinstate always tells the apps, also when the hub had that status already. An app that missed the first message stayed out of step.
- **Limits and bans.** An IPv6 network (a /64) counts as one visitor, so changing the address inside it gives no new tries and does not get around a ban.
- **Account deletion.** The hub now names every file of your bio pages to BioHop, also the cover, the preview picture, the favicon, gallery pictures, audio, PDF files and the pictures of saved versions. Those could stay behind when BioHop was not reachable at that moment.
- **Settings, Delete account.** On a phone the last step opened mostly above the screen, so you saw little more than Cancel. It now opens in the middle of the screen. A wrong password there is now explained at the top of the page; before, the page came back without a word.
- **Two-factor sign-in.** An account without recovery codes got a server error when it entered a wrong code, and again on the Settings page. Sign-in now says the code did not work, and Settings says that no recovery codes are left.
- **Google sign-in.** The messages after a refused Google sign-in are in your language, and the link to create an account shows only when that would help.
- **Announcements.** A form that was refused keeps the app, the level, the dates and "publish now", and shows its error once. Changing an announcement without naming an app no longer turns it into one for all apps.
- **Refusals in your language.** Messages about passwords, profile photos, two-factor codes, automatic sign-out, suspended accounts and the security check appeared in English whatever the language.
- **Feedback.** Pictures between 2 and 5 MB are accepted on servers with PHP's standard limit of 2 MB. The form promised 5 MB, but PHP refused them first. The same goes for profile photos up to 6 MB.
- **Home page.** The GitHub numbers load on a hub without a GitHub token. The hub asked for more in one go than GitHub allows without one, so numbers stayed empty or old. It now takes a few repositories an hour, and the total shows once all are in.
- **Sign-up.** The weekly update of the list of throwaway e-mail addresses tries three times and logs why it failed. The last good list stays in use.
- **Background jobs.** A job that was cut off by a crash or a restart runs again after a few minutes, two hours at most. It could stay blocked for a day, and the app checks with it.
- **Settings, API keys: a new key can be revoked at once.** A key you just made appears in the list with its Revoke button right away. The page used to reload after ten seconds to show it, which could take the key away before you had copied it; now it stays until you close its box. Revoking no longer reloads the page either.
- **Suspended and deleted accounts.** Every app now hears at once when the keys of an account stop working, also when an admin revokes them.
- **FAQ.** The answer about the API gave an address that does not exist. It now shows the address of the LinkHop API.
- **robots.txt.** On your own hub it names your own sitemap. It pointed search engines to the sitemap of hel.ink on every install.
- **Dashboard.** On a window between 1100 and about 1255 pixels wide the boxes under My apps ran past the right edge and the page scrolled sideways. They now stay inside the page.
- **Usage tiers.** The two boxes stuck out of their column on a wide screen. They now line up with the text.
- **Dashboard, FileHop.** The card says that converting happens on your device. "Uploads: Never" was wrong once you use Save to PixelHop or Send.
- **Settings, Two-factor.** Right after a new sign-up or a sign-in with Google, turning two-factor on now shows the confirmation and your recovery codes. You were sent to the code page instead and never saw them.
- **Two-factor code page.** You can type a recovery code on a phone: the field no longer opens a number pad. Spaces in a code do not matter, and the page sends you on when two-factor was turned off in the meantime, where it used to fail.
- **Sign-up.** A mistake in the form no longer counts as an account made. After three mistakes everybody on the same connection had to wait an hour. If your connection made too many accounts, the form keeps what you typed and says when to try again.
- **Settings, sign-in list.** On a phone, a long IPv6 address no longer runs over the location next to it.
- **Announcements.** A long web address in an announcement no longer makes the page scroll sideways.
- **For app operators.** A silent sign-in check (prompt=none) for an account that has not confirmed its address answers login_required instead of showing a page.
- **Password and email changes.** The window in which you change your password, email address or two-factor stays signed in. When LinkHop or BioHop runs beside the hub, it was signed out a moment later, and a sign-in made after signing out could end by itself.
- **Sign in and sign-up.** The Show buttons beside the password fields can be reached with the keyboard.
- **Self-hosting on a plain http address.** A hub at home that you open by its name or IP address over http shows its styles, and its menus work. The page asked for them over https, where nothing answered.
- **Self-hosting, one database for several apps.** A suspension, a deletion or a sign-out reaches every app within seconds again. The hub, LinkHop and BioHop took jobs from the same queue, so one app often picked up a message it could not read. The hub has its own queue now ("hub", DB_QUEUE), and update.sh moves what was waiting. If your worker runs with --queue=default, change that to --queue=hub.
- **Menu on a phone.** With a keyboard or a screen reader you stay inside the open menu, Escape closes it, and you are back on the button that opened it. A closed menu is skipped, and it no longer lies over the page while the page loads. The dialog that deletes your account holds the keyboard too.
- **Settings and launcher.** Dates of sign-ins and activity are written in your language and in your timezone, and the lines of the activity log are translated. The date filter counts the days of your timezone.
- **Announcements and home page.** Dates in Japanese, Chinese and the other languages have the order that language uses.
- **All pages, colours.** Grey text, small coloured labels and links are darker in the light theme and lighter in the dark one, so they can be read everywhere. Some of them, such as the line above an announcement, were very faint.
- **All pages, keyboard.** The element you are on with the Tab key has a solid line around it in every theme. It was a pale shadow that was hard to see.
- **All pages, footer and language menu.** The small grey text is darker in the light theme, and voice control finds the language button by the letters it shows.
- **Self-hosting, without captcha keys.** Sign-in and sign-up work on a hub that has no Cloudflare Turnstile keys: the new setting TURNSTILE_ENABLED=false goes without that check, the rate limits stay, and install.sh sets it when you give no keys. With the check on and no keys, the forms say what is missing. They used to refuse everybody without a word.
- **Self-hosting, install.sh.** Run again, it keeps your address, port, database, mail server and keys, and it asks before it starts another database. It checks for the PHP extensions gd and intl before it begins, and the SQLite file is readable for its owner only. A password that begins with a single quote is saved as you typed it.
- **Self-hosting on a plain http address, in production.** Links and styles stay on http when APP_URL begins with http.
- **Home page, status page, help and the other pages that inform.** They answer while the database is down, also with the sessions and the cache in the database, which is the default. You stay signed in: the page only shows itself as to a guest until the database is back. Sign-in, feedback and announcements need the database.
- **Help, FAQ, Contact and the menu on phones.** On a hub of your own they name your addresses, your mail addresses and the apps you have. They used to lead to the apps and the status page on hel.ink. The titles of the app guides are translated.
- **Verify your e-mail.** The page names the address that sent the mail, also on a hub of your own.
- **Two-factor codes.** A recovery code sent twice at the same moment opens one session.
- **All pages, on phones.** Pages no longer scroll sideways, checked down to a width of 320 pixels in all nine languages: long button labels, names without a space and long titles of announcements break into a second line.
- **Admin, Announcements.** The times you type for the start and the end count in your own timezone, and the form names it. They were read as UTC. An end in the past or before the start is refused.
- **Settings.** A username that is refused stays in the field, next to the reason.
- **Screen readers.** Settings, the page of an account in Admin, API documentation and the page after an account is deleted have headings in order and a main area, and the page that asks for your password again has a title.
- **Colour sets Mist and Sand.** Labels on a coloured background can be read in the dark, and small links in Sand are a little darker.
- **Self-hosting, update.sh and uninstall.sh.** When an update stops in the migrations, update.sh prints the commands that put the database back. It also finds the dump program of newer MariaDB packages. The SQLite file of an older install is no longer readable for other users of the computer. uninstall.sh --purge removes the copies of .env too and leaves the program's own files alone, so the folder can be installed again.
- **Logo files, status.json and the other public files.** They no longer set a session cookie. A cache between the hub and a visitor may keep these files, and it could have given one visitor's cookie to the next.
- **Self-hosting, uninstall.sh --purge.** It names every file and folder before it asks, and deletes only what the hub made itself. Files of your own next to them stay and are listed. It used to empty the backups and storage folders completely, and a DB_DATABASE that named a folder took that folder with it.
- **Self-hosting, a disk that is not connected.** When the SQLite file is missing, update.sh stops and install.sh asks first. Both used to make an empty database in its place.
- **Self-hosting, the scripts.** The commands they print can be copied when the folder has a space in its name, and install-family.sh finds apps in such a folder. start.sh and start-all.sh say so when an older copy still runs, where they used to start a second worker next to it. install-family.sh no longer picks a port that a program of another user, such as Docker, already has.
- **Email addresses and formatted text.** The libraries that check email addresses and clean formatted text are updated. Faults in the old versions were reported on 28 December.
- **Home page of a new hub.** A hub without apps no longer shows "0 apps", an empty list and a grey section about signing in to apps. A script error on that page is gone too.
- **Dashboard, Account health.** The words of the × button no longer lie over the title when you point at it or reach it with the keyboard. The keyboard line in dialogs, on the × and around the first item of the sidebar is complete and clear.
- **App pages.** The main button, the numbers and the last box on the page of each app have white text you can read: the colour of the app is darker there. The pages also open while the database is down, like the other pages that inform.
- **install.sh, address in your network.** With an address such as http://hub.home.example:8000 the built-in server now answers other computers too. It listened on this computer only, so the address the installer printed did not open anywhere else. For an address that needs a proxy, install.sh now says so. self-hosting.md has a table of who can reach the server.
- **Self-hosting, check against bots.** A line TURNSTILE_ENABLED= with nothing behind it counts as on. It switched the check off without a word, also with both keys set. Write false to go without it.
- **Settings, Two-factor.** The code to turn it on may have a space, as your authenticator app shows it (123 456). Sign-in took it already.
- **Admin, Accounts on a phone.** A long email address wraps. It pushed the whole list off the side of the screen, and on the page of one account long names in the activity did the same.
- **Page titles.** Sign-in, sign-up, password reset, two-factor, email confirmation and the welcome page have a title of their own in the browser tab. All eight were called "HOP". The menu in the sidebar has a name for screen readers.
- **A hub of your own.** The home page, About, Products and the page of each app name the addresses of your apps. They still named hel.ink/l/, hel.ink/b/, p.hel.ink and n.hel.ink.

## [1.7.0] - 2026-12-27 - A hub that lists only its own apps

A new hub now walks its owner through the first steps, and a self-hosted hub no longer sends anyone to hel.ink.

### Added

- **Set up your hub.** On a new hub the owner sees a short checklist on the launcher instead of an empty "My apps": choose and install apps, connect them, turn on two-factor and invite people, with a button to Admin → Apps. It also says when e-mails are only written to the log and when the app checks have not run yet. Before this, a fresh hub showed six apps that were not there and gave the owner nothing to do next.
- **Admin → Apps.** The page at /admin/apps lists the apps of this hub with their status and health. The owner can add an app (its secret is shown once, together with the command to paste into the app's installer), switch an app off or on, and make a new secret; the old secret keeps working for one hour. The page is in all nine languages.
- **Admin menu.** Admins have an Admin group in the sidebar (Accounts, Manage announcements and, for the owner, Apps) and an Admin entry in the account menu. The admin pages could only be reached by typing their address before.
- **Welcome page.** After sign-up a new account sees a short HOP ID welcome in its own language (your account, your apps, how to keep it safe) with one button to the launcher. The old page was a LinkHop tour in English.
- **Cancel two-factor setup.** You can cancel a two-factor setup you started, and a wrong code is explained in plain words under the code field. A half-finished setup could not be undone before.
- **Commands for self-hosters.** php artisan hop:app-add (with --url) adds an app to the hub: its row in the app list with its own icon, colour and order, its secret, the hub's .env and family.list. hop:app-remove takes it off again and hop:apps lists what is there. These replace the tinker lines the installers used to run.
- **Moderation tables.** The hub now creates the moderation tables that LinkHop and BioHop share (IP bans, blocked domains, abuse reports and flags), so BioHop works on a hub without LinkHop.
- **Joining with existing accounts.** An app that ran on its own can send its accounts' e-mail addresses to POST /api/apps/{app}/match-emails, signed with its secret, and learn which of them already have a HOP ID with a confirmed e-mail. Nothing else about the accounts comes back. A request holds up to 500 addresses, and an app can send 10 requests a minute. The installer uses this to say who will be linked before the app joins. The self-hosting guide (self-hosting.md in the docs folder) explains the details.

### Changed

- **Only the apps this hub runs.** The sidebar, the launcher, the footer and the public product pages list only the apps that are installed and switched on here, at this hub's own addresses. "Open Imperium" shows only when Imperium is installed. A self-hosted hub never links to hel.ink, so its visitors no longer meet dead links or links to someone else's site.
- **One name.** The account is called HOP ID and the site HEL.ink everywhere. "Hop Easy Link" is gone from the menus, the page titles, About, FAQ and Help in every language, and the project pages and READMEs call the account portal HOP ID.
- **About, FAQ and Help.** The sign-in address these pages mention is this hub's own, so a self-hosted hub no longer points to hub.hel.ink.
- **Fonts and app marks on a self-hosted hub.** A hub that does not run on hel.ink loads the family fonts, floating tiles and app marks from its own /hop-assets/ (HOP_ASSETS_BASE changes this). Its visitors used to fetch them from hel.ink on every page.
- **Sidebar foot.** Help, Feedback, Terms, Privacy, Changelog and GitHub now sit under one "More", followed by "Part of HEL.ink". The colour choice moved to the account menu and the second Announcements link is gone. The foot used to be longer than the menu.
- **Sign-up.** The Terms open in a new tab without ticking the box, so you can read them before you agree. The tick and what you typed stay after a failed attempt, and the button says what is missing instead of staying grey. "Continue with Google" shows only when Google sign-in is set up; before, it could lead to an error.
- **Launcher.** Delete account moved to Settings, and the launcher links to Manage data instead, so the button no longer sits next to everyday ones. App cards say what the app does instead of showing its address, and only the owner sees "Not checked yet" (members used to see "Unknown").
- **Accounts page.** The page is translated, shows whether an e-mail is verified and whether two-factor is on, uses cards on phones, explains app problems in plain words with the technical details folded away, and asks before it suspends or deletes an account.
- **Settings, activity log.** The log shows 25 entries a page with Back and Next, and a type filter next to the dates lists only the kinds of entry your log has. The filters stay on when you change page. It used to show 50 entries in one long column.
- **Goodbye and suspended pages.** If you are still signed in and open /goodbye, you go to your launcher instead of reading that your account was deleted. The suspended page is translated, shorter, and gives this hub's support address (SUPPORT_EMAIL) instead of always support@hel.ink. Both pages still open when you are signed out, because people land there right after being signed out.
- **Error pages.** The 403, 404 and 500 pages use the family error page, with Back, the way home, Status and Help, instead of a dead end.
- **Feedback.** The form starts with Problem chosen, since most reports are problems.
- **Installing the hub.** install.sh ends with a checklist of HOP apps to install next to the hub. You can also name them with --apps linkhop,biohop, or install none with --apps none. With --yes and no --apps it installs no app and tells you how to add one later.
- **Installing the family.** install-family.sh shows a numbered checklist: type numbers to tick apps, a for all, n for the hub only, and Enter to start. It also works when piped from curl into bash. The --apps list is checked before anything is installed, each app is installed once, Imperium is offered as the admin panel, and every app gets its own port. --add APP, --update and --remove APP work on the apps listed in family.list, and start-all.sh starts whatever family.list lists.
- **Updating and removing.** update.sh registers newly added apps so they receive account events, and shows the app list (hop:apps) at the end. uninstall.sh lists the apps that still use the hub. A dry run (--dry-run) of a fresh install shows every step, and --help no longer lists hub options the hub does not use.

### Fixed

- **Profile photo.** A photo over the size limit gave "The avatar failed to upload." or a technical size message. It now says the photo is too large and gives the limit, in your language.
- **Two-factor sign-in.** A wrong code showed "The provided code is invalid." in English whatever the language. It now says the code did not work and to check the time on the phone, in your language.
- **API tokens.** Settings reloads ten seconds after a new token is made, and the token disappeared with it, often before it was copied. The reloaded page now shows the token one more time, next to it in the list.
- **Admin → Apps.** A status request that was neither on nor off removed the app, as if it had been turned off. Such a request is now refused and the app stays as it was.
- **Notices.** After saving the profile or changing the password, Settings showed a code like "profile-updated". It now says "Profile saved." or "Password changed." in your language. The two-factor, announcement and account notices for admins are translated too.
- **Announcements.** Saving or editing an announcement through a request without the App field gave a server error. It is now saved for all apps.
- **Two-factor setup.** Entering a code in a second tab after the setup was cancelled showed a server error. Now it says there is no setup waiting and how to start again.
- **Profile photo.** When a photo does not load, your initial is shown instead of a broken picture.
- **Imperium, owner filter.** Filtering accounts by the owner role now finds the owner named in SUPERADMIN_EMAIL as long as no one has been given the owner role yet. The list used to say "Nothing matches" although the owner exists.

### Removed

- **/profile.** The old profile page now sends you to Settings, where the same settings live.

## [1.6.0] - 2026-11-16 - Send feedback from every app

### Added

- **Feedback page.** Anyone, signed in or not, can now send feedback on one page: choose Problem, Idea or suggestion or Other, write a message and add one screenshot by choosing a file or pasting it. The page shows exactly what is sent along (the app and screen you came from, its version, your browser and screen size, your language, your IP address and, when you are signed in, your HOP ID username) and says that reports are read but not answered one by one. It opens on the hub address and also on the main address. Reason: reporting a problem needed an e-mail, and most people never wrote one.
- **Feedback links.** The sidebar of the dashboard now has Feedback as its second item, right after Help, and the page footer, Help, Contact and the sign-in pages link to the same page. The other HOP apps will link here too. Reason: a form nobody can find does not help.
- **Screenshots.** A screenshot must be a PNG, JPEG or WebP picture up to 5 MB. It is saved again as a new picture, so hidden details such as the place where a photo was taken are removed, and it is kept where it cannot be opened from any web address; only the people who run HOP can see it. Reason: a screenshot can show private things.

### Changed

- **Privacy page.** It now says what a feedback report keeps and for how long: the IP address is deleted after 30 days, a finished report after 180 days and any other report after 12 months. Reason: the page has to say what the hub really does.
- **Your account data.** Deleting your account now also deletes the reports you sent, together with their screenshots, and the download of your account data lists them. Reason: what you wrote is your data too.
- **Usernames.** The name feedback can no longer be chosen as a username. Reason: it is now an address of the site.

## [1.5.1] - 2026-11-16 - Clearer pages for search engines

### Fixed

- **Pages of PayHop and FileHop on the hub.** The "All Features" button on these two pages led to an address that does not exist, so it is gone; the other four apps keep it. Reason: a button that opens an error page is a dead end for visitors and counts against the site in search results.
- **Home page, Learn more.** Each "Learn more" link now says which app it is about (for example "Learn more about LinkHop") for screen readers and search engines, in all nine languages. It looks the same as before. Reason: five links with the same words do not tell anyone where they lead.

### Changed

- **Page descriptions.** Every public page now has its own short description for search results and link previews, in all nine languages, instead of one shared sentence on 15 pages. The descriptions of the app pages are cut at the end of a sentence so they are not shortened in the middle by search engines. Reason: search engines treat many pages with the same description as pages about the same thing.
- **Server settings.** Asking for the file name index.php directly now answers "not found" every time. Reason: it was seen answering a server error now and then, which search engines read as a fault of the site.

## [1.5.0] - 2026-11-14 - One place for announcements

### Added

- **Announcements for the apps.** The hub now publishes the live announcements as a plain list at its announcements.json address, for every app or for one app only. The other HOP apps can show them on their dashboards. Reason: announcements were typed in one place but no app could read them.

### Changed

- **Dashboard.** The dashboard now shows one announcement card, like the other apps: an urgent one first, otherwise the newest. A normal announcement can be hidden for a week with the Hide button, an urgent one cannot, and a link leads to the full list when there are more. Reason: up to three cards at once made the page busy.
- **Announcements pages.** The public announcements list and each announcement page now follow your language in all nine languages, including the dates and app names. The text of an announcement stays in the language it was written in. Reason: the page labels were always English.
- **Dashboard sidebar.** The foot of the sidebar is now a short list going down: Help, Terms, Privacy, Changelog, GitHub and Announcement, then a line saying the hub is part of Hop Easy Link. It scrolls together with the menu, so it can be reached on a short screen and in the phone menu. Reason: the same foot is now used in every HOP dashboard, and the hub had only two links.
- **Dashboard colours.** The sidebar of the dashboard has a new Colours choice with three sets: Classic (as before), Mist and Sand. Mist and Sand change the accent colours and the soft background and card colours, and the choice is remembered in this browser and shared with the other HOP apps that offer it. Reason: one colour choice for the whole HOP family. Public pages keep the Classic colours.
- **Dashboard, Delete account.** The Delete account button now opens the delete section of Settings directly. Reason: it used to leave you at the top of the Account tab.

## [1.4.0] - 2026-11-14 - Confirm it is you

### Added

- **Signing in to an app.** An app can now ask the hub for a sign-in that is recent before it lets you do something sensitive. If your last sign-in is older than the app asks for, the hub shows the sign-in page once more, with the note that it needs to confirm it is you, and takes you straight back to the app after you sign in. Reason: until now an app could not tell a sign-in from a minute ago from a browser left open for weeks. The sign-in time is only counted when you really sign in with a password, with Google, by signing up, or with the code of two-factor sign-in, never when the browser remembers you, and only this browser is signed out, not your other devices.
- **Settings, Account.** The delete section now has its own link, so an app can send you straight to it: opening it shows the Account tab and scrolls down to Delete account. Reason: the apps said where to delete the account but could only point at the top of the page.

### Changed

- **Settings, Delete account.** The warning now names every app whose data goes with the HOP ID: LinkHop, BioHop, PixelHop, NoteHop, FileHop and PayHop, in all nine languages. Reason: the old text listed only some kinds of data and left out FileHop and PayHop.

## [1.3.3] - 2026-11-14 - Settings stay put, calmer changelog

### Fixed

- **Settings, API tokens.** Revoking or creating an API token, or entering a wrong value in that form, now leaves you on the API tokens tab with the result message, instead of throwing you back to the Account tab. Reported after a hand test: the page reloaded without remembering the tab.
- **Settings, two-factor.** A wrong password when turning two-factor on or off, or when renewing recovery codes, now keeps you on the two-factor tab and shows the message there. The same rule as for tokens was missing in these forms.
- **Settings, language.** Changing the language while on another tab of Settings no longer jumps to the Account tab, because the tab now stays in the address.
- **Settings, API tokens without scripts.** When scripts are blocked, a newly made token is now shown once on the page. Before, the token was made but never displayed, so it could not be copied.
- **Public pages for members.** For a signed-in person, the logo and the Back link on the announcements, status and changelog pages, the app list in the top bar and the Open buttons now lead to the dashboard instead of the public home page. Visitors who are not signed in still go to the public home page. Reason: members found themselves on the public site when they only wanted to go back.
- **Launcher, PayHop.** The Open button on the PayHop card now starts at PayHop's own dashboard, as it does for the other apps, instead of its public start page. Reason: signing in through the launcher should end where your work is.
- **Error pages.** On the page-not-found and the something-went-wrong pages, the button back now says "Back to your dashboard" and leads there when you are signed in, and keeps leading to the home page when you are not. Reason: signed-in people were sent to the public home page after a wrong address.

### Security

- **Software update.** The web framework the hub runs on was updated to a version that fixes a reported weakness in how background tasks report their output. Reason: the dependency audit had started to flag the old version.

### Changed

- **Changelog page.** The page now shows one card per release of each app, with a short title and a list of what changed, where, what it means for you and why, instead of a stream of commit and pull request titles. The text of the entries stays in English; the page labels are in all nine languages. Reason: the old list was hard to read and showed internal wording.
- **Changelog history.** Every earlier release of the hub was rewritten in the same plain form.

## [1.3.2] - 2026-11-14 - Public pages and cookies

### Fixed

- **Public pages in other languages.** Pages that follow the chosen language (home, about, privacy and the other information pages) now tell shared caches that the answer depends on the language cookie. Effect: a visitor no longer receives a page in somebody else's language from a cache. Files and the public numbers are unchanged, and signed-in pages are still never stored.
- **Cookies on a first visit.** A visit without a language cookie no longer receives clean-up cookies, so a plain page answer carries no HOP cookie at all. Choosing a language with the language link sets only the one cookie for all HOP sites. A browser that still holds the old cookie is cleaned up once, as before.

## [1.3.1] - 2026-11-12 - One theme and one language for the whole family

### Changed

- **API page and token form.** The page no longer claims that one token works at every HOP API. Hub tokens are for LinkHop; the form offers only what LinkHop accepts, and PixelHop, which has its own keys, is listed separately with where to make them and read about them. A new token can no longer carry a PixelHop permission; a token that already does keeps working. Reason: people tried hub tokens at PixelHop and got refused. Shown in all nine languages.
- **Theme and language.** The light or dark choice and the language are now one choice for the whole family: set it on hel.ink and it holds on hub.hel.ink and the other way round, and the page is drawn in the right theme from the first moment. An old saved choice is moved over once. Reason: choices made in one HOP app were not followed in the next.

### Security

- **Software update.** A library used for encryption was updated to fix a reported weakness that let a crafted key use up processor time. The security audit of dependencies is clean again.

### Added

- **Checks.** New automatic checks cover the token form, the API page, the cookie rules and the first-paint theme script, so these behaviours do not break again unnoticed.

## [1.3.0] - 2026-11-12 - Faster sign-in and sign-out, safer accounts

### Changed

- **Signing in.** Signing in no longer waits for outside services. The login is recorded at once and the place and proxy lookups for the history are done in the background, so a slow lookup cannot hold you up. Until then a new history row shows no place. Reason: a slow or unreachable lookup service made sign-in slow.
- **Signing out.** Signing out no longer walks your browser through every app. The hub tells the apps to end your session in the background; an app's session ends within a second or two. Reason: the chain of redirects was slow and could stop halfway when one app was down. If the background delivery fails, the apps notice within five minutes.
- **Account events.** An event that cannot be delivered to an app after all retries is now counted and shown to the administrators, without any personal data. Reason: failed deliveries used to go unnoticed.

### Added

- **Sign-up.** Throwaway e-mail addresses are refused wherever an address is set: sign-up, changing your e-mail address and a new Google sign-up. Existing accounts are not touched. Reason: many fake accounts came from such addresses.
- **Administration.** Imperium can now create, edit, publish, unpublish and delete announcements through the hub, and shows each account's API tokens (never their values) and ten recent logins. Reason: announcements could only be managed on the hub's own old pages.
- **Administration rules.** Suspending an account, deleting it or changing its roles now needs a named administrator, an administrator cannot suspend or delete their own account, and only an owner can change roles. Reason: these actions must always be traceable to a person.

### Security

- **Google sign-in.** An account that is already linked to a Google account signs in to that account only, and no sign-in can move a Google link from one account to another.
- **Accounts that never verified their e-mail.** When Google proves the address of such an account, the password of the earlier sign-up is replaced and its sessions, tokens and two-factor settings are removed, so nobody who registered an address first can keep access. A reset of the password by e-mail does the same. Reason: someone could register another person's address before they did.
- **Changing e-mail or password.** Changing your e-mail address needs your current password, tells the old address and ends your other sessions. Changing your password, turning two-factor off or setting a password after a Google sign-up also ends your other sessions. The session you are using stays. In the apps you may have to sign in again once.
- **Suspending an account.** Suspending now also ends the account's sessions in the hub and in the apps at once, and removes its API tokens.
- **Messages.** The notice about an e-mail change is in the account's language and shows the new address only in part.

## [1.2.0] - 2026-11-11 - PayHop joins the family

### Added

- **Family.** PayHop (pay.hel.ink) is the seventh HOP app. It has its own page, its card on the home page and dashboard, entries in the FAQ, help, privacy and terms texts, and appears in the family menus, in all nine languages. Its dashboard card shows no numbers because it only keeps payment methods for people who choose to save them.
- **Terms.** A new version of the terms (2026-11-11) names FileHop and PayHop. It is not required of anyone yet; the earlier text is unchanged.
- **Recovery.** The command to turn off two-factor for an account that lost its authenticator is now official, so support has a safe way back in for people who lost access. It leaves a record without any secret.
- **Imperium.** Accounts with a role get an Open Imperium button in the top bar, in nine languages.
- **Quiet sign-in check.** Apps can ask the hub whether you are still signed in without showing any page. Reason: apps need to notice a sign-out elsewhere without interrupting you.
- **Site map.** The hub now serves its site map, which answered not found before, so search engines can list the pages.

### Changed

- **Home page, One account.** The picture of how one account serves every app is now a globe you can turn, with each app on its surface. Without scripts or with reduced motion the flat version is shown as before.
- **Home page text.** The small numbered labels are gone, and the text no longer says how many apps there are, so adding an app does not make it wrong.
- **Dashboard.** Cards and panels have a clearer outline in light and dark, the app cards sit in equal columns, and the gaps are even. The Open button on the FileHop card goes to the FileHop dashboard instead of its public page. The FileHop card shows its numbers so it is as tall as the others.
- **Administration pages.** The hub no longer offers an Admin section: signing in always leads to the dashboard, and accounts with a role get one shortcut to Imperium. Reason: the hub is for people and Imperium for administrators.
- **Owner account security.** The owner account may now turn on two-factor, confirm it and renew its recovery codes for itself, because Imperium refuses an account without it. Turning it off stays blocked, and nobody else can touch the owner's two-factor.
- **Public pages.** The hop-assets logos and visuals were refreshed for all apps (a new look for the LinkHop and BioHop marks, one logo without text per app, each app name in its own typeface, scenes that finish drawing on the home page, and a more even layout of the boxes on the information pages). Reason: the family looked uneven.
- **Documentation.** The documentation site and the READMEs list seven apps in nine languages, and the install guides cover PayHop and FileHop.

### Fixed

- **Status page.** The last 24 hours of failures show one row per app with a dot, the count, the time of the last failure and a small strip of the day, and a calm message when there is none.
- **Sign-out.** The hub can send you back to the app you left after signing out, but only to an address that belongs to a HOP app; anything else leads to the hub home. Reason: signing out of an app used to end on the hub home page.
- **Footer.** The HOP strip is the first row, the language row is gone from the footer (the language menu is in the top bar), and the copyright line is right-aligned on desktop and centred on phones.
- **Changelog page.** The history had stopped at 4 November because it was built from stale data; it was rebuilt and a check now fails when it falls behind.

## [1.1.0] - 2026-11-10 - Shared dialogs and a cleaner dashboard

### Added

- **Dialogs.** Questions and warnings now appear as one shared HOP dialog in every app instead of the browser's own boxes, with a red button that names what will be deleted, keyboard use first and no motion under reduced motion. Reason: the browser boxes looked different everywhere and could be blocked.
- **Reminders.** Reminder cards on the dashboard can be hidden for a week.
- **Documentation.** A guide lists every place to change when a new app joins the family.
- **Translations.** The FAQ, help, contact, about, app pages and status texts that were still shown in English now appear in every language.

### Changed

- **Controls.** Buttons, inputs and menus follow one shape and size across the dashboard, Settings, sign-in and administration pages, with text of 16 px and touch targets of 44 px on phones. Reason: controls looked different from page to page and were small on phones.
- **Look.** A calmer, flat look is available as an optional Clean style in Settings; the HOP look stays the default.
- **Dashboard.** The top bar title and the Deleted badge are translated, links that open a new tab show an arrow, the logo opens the HOP ID dashboard and the sidebar lists the HOP family.
- **FileHop.** FileHop gets its own pixel logo and amber colours, appears in the home page diagram (it was missing), and is named in the privacy, terms and FAQ texts. The languages answer in the FAQ now lists the nine languages (it named eight, including Arabic).

### Fixed

- **Settings.** The shortcuts to the security, data and tokens tabs open the tab they name, and on phones the active tab is scrolled into view.
- **Apps list.** The hub reports LinkHop's abilities from its own record instead of a fixed list.
- **Sign-in history.** Hand-offs from an app are no longer counted as real sign-ins.
- **Google sign-in.** Starting Google sign-in while no terms are required failed with an error; it now works.
- **API page.** It names the real addresses and documentation of LinkHop and PixelHop and no longer links pages that do not exist at BioHop and NoteHop.
- **Status.** The status page answers while the database is down, with no numbers, as the home page already did.
- **Goodbye page.** It follows the visitor's language and speaks of HOP, not LinkHop.
- **Error pages.** The expired-page, too-many-requests and not-found notices follow the chosen language.
- **Odd requests.** Forged values sent as lists in the address or forms now count as missing instead of causing an error page.

### Security

- **Profile photos.** A photo above 50 megapixels is refused before it is opened, and uploads are limited to 20 a minute.

## [1.0.0] - 2026-11-04 - First stable release

The first stable release of the hub. Everything below existed before and from now on later releases build on it.

### Added

- **HOP ID.** One account for LinkHop, BioHop, PixelHop and NoteHop, with sign-up and sign-in by e-mail or Google, e-mail verification, password reset, two-factor with recovery codes, a bot check, a profile with a photo and API tokens.
- **Single sign-on.** Signing in at the hub signs you in to the apps, and signing out at the hub signs you out of them. The secrets that protect this can be changed without downtime.
- **Account events.** The hub tells each app when a profile changes, an account is suspended, restored or deleted, or sessions end. Deliveries are signed and retried. Reason: apps must follow the account without asking you again.
- **Administration for Imperium.** A signed interface lets the administration app see accounts, statistics and logs and act on accounts. Owner accounts and the configured main administrator are protected from these actions.
- **Public site.** A home page that tells the story of the family, one page per app, terms, privacy, FAQ, help, about, a status page that checks every app, live numbers from the project page, and a history page.
- **Dashboard.** A launcher for the family, a card with numbers per app, and the same frame as the apps: a sidebar with the HOP family and a top bar with the main action, language, theme and account.
- **Shared look.** Logos, fonts and the home page engine are served from the hub in fixed versions so every app looks the same.
- **Languages.** The interface, READMEs and documentation site are in English, Chinese, German, Indonesian, Japanese, Portuguese, Spanish, French and Russian. Arabic and right-to-left layout were removed.
- **Self-hosting.** Install and update scripts, a documentation site and a security policy let others run their own copy.
- **Terms.** New accounts can be asked to accept a versioned set of terms; it is off until the owner turns it on.

### Security

- **Signed-in pages.** They are never stored by the browser, so Back after signing out does not show them again.
- **Onboarding and tickets.** The pages after sign-up need a signed-in account, recovery codes are compared strictly, return addresses are checked, and the public status data carries only public fields.
- **Old records.** Sign-in history and activity records are deleted after 90 days; backup copies are kept for 14 days on the same server, and the privacy page says so in all nine languages.
- **Deleting an account.** It also removes the data the apps hold, and the hub checks that each app did.
- **Links.** Links to encrypted NoteHop notes (the key is in the part after the hash sign) are refused, and pages are fetched only from the addresses that were checked.
- **Pictures and fonts.** They come from the hub's own host, and flags are country codes, not pictures from another site.

### Changed

- **Audit fixes.** Error pages follow the visitor's language and the language cookie works when sessions are shared between hosts.

[Unreleased]: https://github.com/navi-crwn/HEL.ink/compare/v1.8.0...HEAD
[1.8.0]: https://github.com/navi-crwn/HEL.ink/compare/v1.7.0...v1.8.0
