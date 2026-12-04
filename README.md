# Ready to Use Admin Panel

Welcome to the **Ready to Use Admin Panel**! This admin panel comes pre-configured with **Spatie Permissions**, allowing you to easily manage roles and permissions for your application. It also includes a comprehensive settings system to manage various site configurations seamlessly.

## Features

- **Dashboard**: Access a centralized dashboard to view important metrics and information.
- **Profile Update**: Easily update your profile information.
- **Admins Management**: Manage admin users efficiently.
- **Admin Roles and Permissions**: Assign roles and define permissions for admin users.
- **Spatie Permissions Integration**: Easily manage roles and permissions using Spatie's powerful permissions package.
- **Settings**: Configure various site settings including general and social configurations.
- **Dynamic Settings Management**: Manage both general and social settings from an intuitive interface.
- **Form Field Type Detection**: Settings fields are automatically rendered as `<textarea>` or `<input>` fields based on the type of data being handled.

## Spatie Permissions

This admin panel leverages the Spatie Permissions package to provide role-based access control. To secure a Livewire component, you can use the following authorization method within the component:

```php
$this->authorize('update:admin', Auth::guard($this->guardName)->user());
```

You can use permissions like:

```php
@can('view:admin', 'guard_name')
    <!-- Content for users who have the 'view:admin' permission -->
@endcan
```

With Spatie Permissions, you can easily define and control what different roles can access in the admin panel.

## Settings Management

The admin panel includes a settings management system that allows you to configure various aspects of your site. Settings are grouped into **General** and **Social** categories:

- **General Settings**: These settings have keys like `site_general_name` or `site_general_textarea_description`. They are displayed under the **General** tab.
- **Social Settings**: These settings have keys like `site_social_facebook` and are displayed under the **Social** tab.

### Field Type Detection

- If a setting key contains `textarea`, it will be rendered as a `<textarea>` field in the admin panel.
- Otherwise, it will be rendered as an `<input>` field, providing a straightforward user experience for data entry.

## Installation

1. Clone the repository:
   ```bash
   git clone https://github.com/SyedMuradAliShah/web.laravel.admin-flare.git
   ```
2. Install dependencies:
   ```bash
   composer install
   npm install
   ```
3. Run migrations to set up the database:
   ```bash
   php artisan migrate --seed
   ```


## To run it

1. Run NPM:
   ```bash
   npm run dev
   ```
2. Serve artisan:
   ```bash
   php artisan serve
   ```

## Usage

1. Navigate to the admin panel.
2. Use the **Settings** tab to manage general or social settings.
3. Use **Admin** to create or update admins.
4. Use **Role Management** to assign or update roles and permissions.

## Curve and GHL patient/appointment sync

Run `php artisan integrations:sync` for a manual two-way sync. The command imports Curve patients and appointments into the local database and pushes changed/unlinked records to GHL, then imports GHL appointments and their attached contacts into Curve and the local database. The scheduler runs this command every 15 minutes, prevents overlapping runs, and appends output to `storage/logs/integration-sync.log`.

Configure Curve credentials as described by the existing `CURVE_*` settings. For GHL, set `GHL_ACCESS_TOKEN`, `GHL_LOCATION_ID`, and either `GHL_CALENDAR_ID` or comma-separated `GHL_CALENDAR_IDS`. The private integration token needs `contacts.readonly`, `contacts.write`, `calendars/events.readonly`, and `calendars/events.write` scopes.

GHL appointments created in Curve also need a matching Curve clinic, provider/dentist, and operatory ID. Set `GHL_CURVE_CALENDAR_MAP` to a JSON object keyed by GHL calendar ID, for example:

```dotenv
GHL_CURVE_CALENDAR_MAP='{"your-ghl-calendar-id":{"clinic_id":123,"provider_id":456,"operatory_id":789}}'
```

Do not use the example IDs; replace them with IDs from your Curve account. If an appointment calendar has no mapping, the sync reports an error instead of creating an appointment with invalid IDs. Contacts are imported into Curve only when attached to a GHL appointment. GHL appointment polling imports appointments from the start of today in each appointment's timezone through the next 365 days; past appointments are skipped. Curve appointment imports start at `CURVE_APPOINTMENT_START_DATE` (default `2000-01-01 00:00:00`), and past appointments are skipped when pushing them to GHL.

Protect the GHL webhook by setting `GHL_WEBHOOK_SECRET` and configuring the GHL webhook to send the same value in the `X-GHL-Webhook-Secret` header. The endpoint is `POST /api/webhooks/ghl`; it processes appointment events immediately, while scheduled polling provides a periodic reconciliation.

Laravel's scheduler needs an operating-system task to invoke it every minute. On Linux, add this cron entry:

```cron
* * * * * cd /path/to/curve-project && php artisan schedule:run >> /dev/null 2>&1
```

On Windows, create a Task Scheduler task that runs every minute and executes `php artisan schedule:run` with the project directory as its working directory. Confirm the Laravel event is registered with `php artisan schedule:list`.

## License

This project is open-source and available under the [MIT License](LICENSE).

## Contribution

Feel free to submit pull requests or report issues. Contributions are always welcome!

## Support

If you need help, please create an issue or reach out to the repository maintainer.

