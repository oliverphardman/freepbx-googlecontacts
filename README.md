# Google Contacts Sync for FreePBX 17

Copies the contacts of one or more Google accounts into FreePBX Contact Manager.

Because this module relies on connections to Google accounts, it's not suitable for corporate environments. Consider using LDAP instead!

> [!WARNING]
> External Contact Manager groups are shared. Everyone who uses the PBX can see every contact you sync.
> This module is mostly intended for homelabbers!

This module downloads contacts from one or more Google accounts and syncs them into FreePBX Contact Manager. It does NOT create or update records in Google.

![Google Contacts Sync admin page showing a connected account and the Google settings](docs/screenshot.png)

## Requirements

- FreePBX 17 with Contact Manager.
- The FreePBX admin pages served over HTTPS on a domain name, such as `pbx.example.com`. Required for Google OAuth.
- Outbound HTTPS access from the PBX to Google.

## Install

```sh
fwconsole ma downloadinstall https://github.com/oliverphardman/freepbx-googlecontacts/releases/latest/download/googlecontacts.tar.gz
fwconsole reload
```

## Set up Google

In the [Google Cloud console](https://console.cloud.google.com/):

1. Create a project and enable the **People API**.
2. Under **Google Auth Platform**, fill in the branding details.
3. Under **Audience**, choose one:
   - **Internal**: only accounts in your Google Workspace can sign in. Recommended if you have Workspace.
   - **External**: any Google account. Publish the app to **In production**, because access granted to an app in
     testing expires after 7 days. Google shows an "unverified app" warning at sign-in and limits the number of users
     of an unverified app.
4. Under **Clients**, create a client of type **Web application**. Add the redirect URI shown on the
   **Applications > Google Contacts** page in FreePBX, exactly as written.

Then on that FreePBX page:

1. Save the client ID and client secret.
2. Optionally enter your Workspace domain to refuse accounts from anywhere else.
3. Choose **Connect a Google account** and sign in. The first sync runs straight away.

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

## Licence

GPL-3.0-or-later.
