# Put the system on cPanel, step by step

Checked against the `webpoint` cPanel account on 23 December 2026.

## Where it is live

The system went live on 23 December 2026 at `https://rentessentials.lk`, in the `rentesse` cPanel account (PHP 8.2, 3 GB of space). The virus scanner there is `/usr/local/cpanel/3rdparty/bin/clamscan`. In that account, use `/home/rentesse` wherever this guide says `/home/webpoint`.

The table below is for the older `webpoint` account.

## What the hosting has

| Need | Your hosting | OK? |
|---|---|---|
| PHP 8.2 or newer | 8.3, with every extension needed | Yes |
| MySQL database | 1 of 1 already used | Not needed: the system uses one SQLite file |
| Disk space | About 206 MB free of 1,000 MB | Tight: see "Disk space" below |
| Free website folder | `public_html` is empty | Yes |
| Domain | 1 alias domain still free | You must choose the domain |

**Never touch the folder `webpoint.web.lk`.** It holds the WHMCS billing website.

## The packages

They are made on the PC in `deploy\<date-time>\`:

| File | What it is | Where it goes |
|---|---|---|
| `1-lms-code-1.zip`, `-2.zip`… | The backend program (Laravel) | Home folder `/home/webpoint` |
| `2-lms-data-1.zip` | Settings, database and uploaded files | Home folder `/home/webpoint` |
| `3-website-1.zip` | The website people see (React) | `public_html` |
| `LOGIN-DETAILS.txt` | New passwords for the main accounts | **Do not upload. Keep it private.** |

**Never put these zips on GitHub or send them to anyone.** They hold the settings, keys and student data.

## Step 1: Connect the domain

1. Buy or renew the domain, for example `mathsfirst.lk`.
2. At the company that sells the domain, set the nameservers to `ns1.xtibox.com`, `ns2.xtibox.com`, `ns3.xtibox.com` and `ns4.xtibox.com`. (These are the ones `webpoint.web.lk` uses. Check with your hosting company.)
3. In cPanel, open **Domains**, then **Create A New Domain**.
4. Type the domain. Keep **Share document root (/home/webpoint/public_html)** ticked. Press **Submit**.

The change can take a few hours to work everywhere.

## Step 2: Turn on HTTPS

1. In cPanel, open **SSL/TLS Certificates** (or **SSL/TLS Status**).
2. Check that the new domain has an active certificate. If not, run **AutoSSL** or ask your hosting company.

Login does not work without HTTPS.

## Step 3: Make the package for your domain

Do this only if the domain is not `mathsfirst.lk`, or if you have added new lessons on the PC since the package was made. Close the backend first, then run:

```powershell
cd "F:\WebPoint\Software\LMS SYSTEM\apps\web"
```
```powershell
npm.cmd run build
```
```powershell
cd "F:\WebPoint\Software\LMS SYSTEM"
```
```powershell
python infra\cpanel\build.py https://your-domain.lk
```

## Step 4: Upload the backend

1. In cPanel, open **File Manager**. You start in the home folder, `/home/webpoint`.
2. Press **Upload** and choose the `1-lms-code` zips and `2-lms-data-1.zip`.
3. Go back to the home folder and press **Reload**.
4. Select a zip, press **Extract**, and extract it to `/home/webpoint`. Repeat for each one.
5. You now have a folder named `lms` next to `public_html`.
6. **Delete these zips from the server.** They take up space and hold private data.

## Step 5: Upload the website

1. In File Manager, open `public_html`.
2. Upload `3-website-1.zip` and extract it here, in `/home/webpoint/public_html`.
3. Delete the zip.
4. Press **Settings** (top right) and tick **Show Hidden Files**. Check that `.htaccess` and `.user.ini` are there.

**If cPanel says the zip "contains a virus" (`Sanesecurity.Foxhole.JS_Zip`):** this rule reacts to any zip that has JavaScript in it. Upload the files from `deploy\<date-time>\work\site` without zipping them: the `assets` files into `public_html/assets`, the rest into `public_html`. cPanel still scans every file.

**If `public_html` already has a `.htaccess` or `.user.ini`:** keep cPanel's lines and add ours below them. Do not replace the file.

## Step 6: Turn on the timer

This sends the weekly notice and the overdue-assignment reminders to parents.

1. In cPanel, open **Cron Jobs**.
2. Under **Common Settings**, choose **Once Per Minute**. If your hosting does not allow it, choose **Once Per Hour**.
3. Paste this command and press **Add New Cron Job**:

```
cd /home/webpoint/lms && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

## Step 7: Check the site

1. Open `https://your-domain.lk/up`. It should say the application is up.
2. Open `https://your-domain.lk` and log in as the teacher with the password in `LOGIN-DETAILS.txt`.
3. Open a lesson, ask the Math tutor a question and open Game Mode as a student.
4. Upload a small PDF as a teacher (see the next part).

## Uploads need the virus scanner

On a live site, the system refuses every upload (homework photos, tutes, payment slips) until a virus scanner is set. The message is "Upload scanning is temporarily unavailable".

1. Ask your hosting company: *"What is the full path of `clamscan`, and can my PHP scripts run it?"* A common path is `/usr/local/cpanel/3rdparty/bin/clamscan`.
2. In File Manager, open `lms/.env` with **Edit** and set the path:

```
UPLOAD_SCANNER=/usr/local/cpanel/3rdparty/bin/clamscan
```

3. Save, then test an upload.

## Other settings in `lms/.env`

| Setting | Why |
|---|---|
| `BANK_NAME`, `BANK_BRANCH`, `BANK_ACCOUNT_NAME`, `BANK_ACCOUNT_NUMBER` | Shown to families on the payment page. Until they are filled in, families are told to ask on WhatsApp |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Needed for "Forgot your password?" emails, and for assignment reminders and weekly summaries by email |
| `APP_URL` | Must be the exact live address |
| `APP_DEBUG` | Must stay `false` on the live site |

## Disk space

The unzipped system uses about 136 MB of the 206 MB that is free, so about 70 MB is left. Every tute, homework photo and payment slip adds more. Check **Disk Usage** each month, and upgrade the plan before it is full: if the disk fills up, the site can stop saving work.

## Updating later

```powershell
python infra\cpanel\build.py https://your-domain.lk --update
```

This makes only the program and website zips. Upload and extract them as in steps 4 and 5.

**Never upload `2-lms-data-1.zip` again after the site is live.** It would replace the live students, marks and payments with the copy from the PC.

Before each update, download a backup of `lms/database/database.sqlite` and the folder `lms/storage/app`.

## If something goes wrong

| Problem | What to do |
|---|---|
| `The "lms" folder was not found` | Extract the `1-lms-code` zips in the home folder, not inside `public_html` |
| Error 500 | Open the newest file in `lms/storage/logs` and read the last error |
| Login does not stay logged in | Use `https://`, and check the certificate |
| Page opens but refresh gives 404 | `.htaccess` is missing from `public_html` |
