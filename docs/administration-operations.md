# Administration operations

## Master data CSV import

Import accepts comma-delimited CSV files up to 5 MB and 500 data rows. Column names must match the category fields displayed on the import page; foreign-key columns contain existing numeric IDs. The application validates the full file and checks duplicates before it offers the confirmation step. Invalid rows block the entire import. A valid preview is private to the authenticated administrator, expires after one hour, and is removed after import or during later preview cleanup.

## Scheduled automation

The application registers scheduled automation hourly in `Asia/Jakarta`. It supports overdue follow-up, upcoming interview, approaching registration deadline, upcoming content schedule, approved selection, payment due, and overdue payment reminders. These rules create deduplicated internal tasks; they do not send WhatsApp or email. A hosting scheduler must invoke Laravel once per minute so due events can run.

On Linux, configure cron with the absolute PHP and project paths:

```cron
* * * * * cd /absolute/path/to/dashboard-mars && /absolute/path/to/php artisan schedule:run >> /dev/null 2>&1
```

For local development, run `php artisan schedule:work` in a terminal and stop it when finished. `php artisan schedule:list` confirms that the application registered the event; it does not confirm that the hosting cron is running.

The current reminder actions run in the scheduler process and write execution attempts, retry counts, outcomes, and errors to `automation_logs`. A queue worker is not required for these actions. If future automation actions are moved onto Laravel queues, configure a persistent worker for the selected `QUEUE_CONNECTION` and monitor failed jobs.

## Deployment

Run `php artisan migrate --force` during deployment. Keep the scheduler process configured after each deployment. Check `storage/logs/laravel.log` and the rule execution history after enabling an automation rule. Do not activate rules in production until the responsible team has reviewed their trigger and action.
