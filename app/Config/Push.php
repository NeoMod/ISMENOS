<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Push extends BaseConfig
{
    public bool $enabled = false;
    public string $vapidSubject = '';
    public string $vapidPublicKey = '';
    public string $vapidPrivateKey = '';
    public string $defaultIconPath = '/favicon.ico';
    public string $defaultBadgePath = '/favicon.ico';
    public string $defaultClickPath = '/app/';
    public int $ttl = 300;
    public string $urgency = 'normal';

    public function __construct()
    {
        parent::__construct();

        $app = config('App');

        $this->enabled = filter_var(getenv('PUSH_NOTIFICATIONS_ENABLED') ?: 'false', FILTER_VALIDATE_BOOL) === true;
        $this->vapidSubject = trim((string) (getenv('PUSH_VAPID_SUBJECT') ?: (getenv('APP_BASE_URL') ?: $app->baseURL)));
        $this->vapidPublicKey = trim((string) (getenv('PUSH_VAPID_PUBLIC_KEY') ?: ''));
        $this->vapidPrivateKey = trim((string) (getenv('PUSH_VAPID_PRIVATE_KEY') ?: ''));
        $this->defaultIconPath = trim((string) (getenv('PUSH_DEFAULT_ICON_PATH') ?: '/favicon.ico'));
        $this->defaultBadgePath = trim((string) (getenv('PUSH_DEFAULT_BADGE_PATH') ?: '/favicon.ico'));
        $this->defaultClickPath = trim((string) (getenv('PUSH_DEFAULT_CLICK_PATH') ?: '/app/'));
        $this->ttl = max(0, (int) (getenv('PUSH_TTL') ?: 300));

        $urgency = trim((string) (getenv('PUSH_URGENCY') ?: 'normal'));
        $this->urgency = in_array($urgency, ['very-low', 'low', 'normal', 'high'], true) ? $urgency : 'normal';
    }
}
