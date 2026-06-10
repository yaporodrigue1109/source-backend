<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\UserManagement\Entities\DriverForfaitSubscription;

class NotifyForfaitExpiringSoon extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:notify-forfait-expiring-soon';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notifie les chauffeurs dont le forfait expire dans 1 heure';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        // Fenêtre : forfaits dont expires_at est entre (now + 55 min) et (now + 65 min)
        // => couvre la tolérance d'exécution de la cron (toutes les minutes)
        $windowStart = now()->addMinutes(55);
        $windowEnd   = now()->addMinutes(65);

        $subscriptions = DriverForfaitSubscription::with('user')
            ->whereNull('expiry_notified_at')           // pas encore notifié
            ->whereBetween('expires_at', [$windowStart, $windowEnd])
            ->get();

        if ($subscriptions->isEmpty()) {
            return;
        }

        $push = getNotification('forfait_expiring_soon');

        foreach ($subscriptions as $subscription) {
            $driver = $subscription->user;

            if ($driver && $driver->fcm_token && $push['status']) {
                sendDeviceNotification(
                    fcm_token: $driver->fcm_token,
                    title: translate(key: $push['title'], locale: $driver->current_language_key ?? 'fr'),
                    description: translate(key: $push['description'], locale: $driver->current_language_key ?? 'fr'),
                    status: $push['status'],
                    type: 'driver',
                    notification_type: 'forfait',
                    action: $push['action'] ?? 'forfait_expiring_soon',
                    user_id: $driver->id ?? null,
                );
            }

            // Marquer comme notifié pour éviter les doublons
            $subscription->update(['expiry_notified_at' => now()]);
        }

        $this->info("Notifications forfait envoyées : {$subscriptions->count()} chauffeur(s).");
    }
}
