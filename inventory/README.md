# Inventory app (PHP + MySQL)

1. **Run it on your computer with XAMPP**
   1. Install XAMPP and open the XAMPP Control Panel.
   2. Start **Apache** and **MySQL**.
   3. Copy this entire `inventory-project` folder to `C:\xampp\htdocs\inventory`.
   4. Open `http://localhost/phpmyadmin`, create a database, and select it.
   5. Open the **Import** tab, choose `schema.sql`, and click **Import**.
   6. Open `config.php`. Set `DB_HOST` to `localhost`, `DB_NAME` to the database name, `DB_USER` to `root`, and `DB_PASS` to an empty string.
   7. Change `APP_PASSWORD` to your own password.
   8. Open `http://localhost/inventory/` and sign in.

2. **Put it online with InfinityFree**
   1. Create a free account at infinityfree.com and create a hosting account with a free subdomain such as `yourname.rf.gd`. Free subdomains receive a free SSL certificate, so use `https`.
   2. Open **MySQL Databases** in the hosting control panel. Create a database and write down the database name, database user, password, and database host name. The host is usually like `sqlXXX.infinityfree.com`, not `localhost`.
   3. Open phpMyAdmin from the control panel, select the database, open **Import**, choose `schema.sql`, and click **Import**.
   4. On your computer, open `config.php` and fill in `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and a private `APP_PASSWORD`.
   5. Upload all files from this folder into the hosting account's `htdocs` folder using File Manager or FTP.
   6. Open the HTTPS subdomain and sign in.
   7. Troubleshooting:
      - **Blank page:** temporarily turn on PHP error display in the host control panel, load the page again, and turn it off afterward.
      - **Cannot connect to the database:** check that `DB_HOST` is the exact SQL host shown by your host, not `localhost`.
      - **Wrong password loop:** check that cookies are allowed and always open the site over HTTPS.
      - **Arabic appears as question marks:** re-import `schema.sql` into a utf8mb4 database and use no alternate import encoding.

3. **Free hosting warning**
   Free hosting does not guarantee uptime. Accounts can be suspended if limits are exceeded, including the 5 GB disk limit and roughly 50,000 hits per day. Free accounts do not provide email. Keep a separate copy of your inventory database on your computer.

4. **Backups**
   Every week or two, open phpMyAdmin, select the database, open **Export**, use **Quick** and **SQL**, and download the file. To restore, open phpMyAdmin, select the database, open **Import**, choose the SQL backup, and import it.

   The Inventory app's Excel export is not a backup. It does not include photos or stock history.

5. **Change the password**
   Edit `APP_PASSWORD` in `config.php`, upload the updated file, and sign in again.

6. **Move to another hosting provider**
   Export the database from phpMyAdmin, import it into the new database, upload all application files, then update `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, and `APP_PASSWORD` in `config.php`.

7. **Automatic deployment from GitHub**
   1. In the GitHub repository, open **Settings → Secrets and variables → Actions**.
   2. Add these three repository secrets:
      - `FTP_SERVER`: `ftpupload.net`
      - `FTP_USERNAME`: the InfinityFree FTP/hosting account username, for example `if0_43690455`
      - `FTP_PASSWORD`: the InfinityFree FTP/hosting account password
   3. Push a change to the `main` branch. GitHub Actions will upload the application files under `inventory/` to InfinityFree `htdocs`.
   4. The workflow never uploads `inventory/config.php`, so the database host, database credentials, and app password remain on InfinityFree.
