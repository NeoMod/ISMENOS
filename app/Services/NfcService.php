<?php

namespace App\Services;

use App\Exceptions\NotFoundException;
use App\Models\NfcTagModel;
use App\Models\UserModel;
use InvalidArgumentException;

class NfcService
{
    private const MODES = [
        'silent_log',
        'confirmation_page',
        'dashboard_redirect',
        'custom_url_redirect',
    ];

    public function __construct(
        private readonly NfcTagModel $nfcTags = new NfcTagModel(),
        private readonly IntakeService $intakeService = new IntakeService(),
        private readonly UserModel $users = new UserModel(),
    ) {
    }

    public function listForUser(int $userId): array
    {
        return array_map(
            [$this, 'publicTag'],
            $this->nfcTags->where('user_id', $userId)->orderBy('label', 'ASC')->findAll(),
        );
    }

    public function create(int $userId, array $payload): array
    {
        $token = $this->generateToken();
        $payload = $this->normalizePayload($userId, $payload);
        $this->validateTag($payload);
        $payload['token_hash'] = hash('sha256', $token);

        $id = $this->nfcTags->insert($payload, true);
        $tag = $this->nfcTags->find($id);

        return $this->withAddress($tag, $token);
    }

    /**
     * Gives the tag a new secret address; the previous one stops working at once. Only the hash is stored,
     * so replacing the address is the only way to get one for an existing tag.
     */
    public function replaceAddress(int $userId, int $id): array
    {
        if ($this->nfcTags->where('user_id', $userId)->find($id) === null) {
            throw new NotFoundException('NFC tag not found.');
        }

        $token = $this->generateToken();
        $this->nfcTags->update($id, ['token_hash' => hash('sha256', $token)]);

        return $this->withAddress($this->nfcTags->find($id), $token);
    }

    private function withAddress(array $tag, string $token): array
    {
        return $this->publicTag($tag) + ['token' => $token, 'short_url' => $this->shortUrl($token)];
    }

    public function update(int $userId, int $id, array $payload): array
    {
        $tag = $this->nfcTags->where('user_id', $userId)->find($id);
        if ($tag === null) {
            throw new NotFoundException('NFC tag not found.');
        }

        unset($payload['token'], $payload['token_hash'], $payload['short_url']);
        $normalized = $this->normalizePayload($userId, $payload, false);
        $this->validateTag($this->mergeTag($tag, $normalized));
        $this->nfcTags->update($id, $normalized);

        return $this->publicTag($this->nfcTags->find($id));
    }

    public function delete(int $userId, int $id): void
    {
        $tag = $this->nfcTags->where('user_id', $userId)->find($id);
        if ($tag === null) {
            throw new NotFoundException('NFC tag not found.');
        }

        $this->nfcTags->delete($id);
    }

    public function scan(string $token): array
    {
        $tag = $this->requireEnabledTag($token);

        $this->nfcTags->update((int) $tag['id'], ['last_scanned_at' => gmdate('Y-m-d H:i:s')]);

        if ($tag['mode'] === 'custom_url_redirect' || $tag['action_type'] === 'custom_url') {
            if (empty($tag['custom_url'])) {
                throw new InvalidArgumentException('custom_url is required for custom URL redirects.');
            }

            return ['mode' => 'custom_url_redirect', 'redirect_url' => $tag['custom_url']];
        }

        if ($tag['action_type'] === 'undo_last') {
            $event = $this->intakeService->undoLast((int) $tag['user_id'], 'nfc_undo', (int) $tag['id']);
        } else {
            $payload = [
                'quick_action_id' => $tag['quick_action_id'],
                'volume_ml'       => $tag['volume_ml'],
                'drink_type_id'   => $tag['drink_type_id'],
                'container_id'    => $tag['container_id'],
                'note'            => 'Logged from NFC: ' . $tag['label'],
            ];
            $event = $this->intakeService->logIntake((int) $tag['user_id'], $payload, 'nfc', (int) $tag['id']);
        }

        $result = [
            'mode'  => $tag['mode'],
            'tag'   => $this->publicTag($tag),
            'event' => $event,
        ];
        if ($tag['mode'] === 'dashboard_redirect') {
            $result['redirect_url'] = $this->baseUrl('/');
        }

        return $result;
    }

    /**
     * Read-only view of an earlier scan by this tag, so its page can be reloaded without acting again.
     */
    public function scanResult(string $token, int $eventId): array
    {
        $tag = $this->requireEnabledTag($token);
        $event = $this->intakeService->eventWithRelations($eventId);
        if ((int) $event['nfc_tag_id'] !== (int) $tag['id']) {
            throw new NotFoundException('Intake event not found.');
        }

        return ['mode' => $tag['mode'], 'event' => $event];
    }

    private function requireEnabledTag(string $token): array
    {
        $tag = $this->nfcTags->findByToken($token);
        if ($tag === null || (int) $tag['is_enabled'] !== 1) {
            throw new NotFoundException('NFC tag not found or disabled.');
        }

        if ($this->users->where('is_enabled', 1)->find((int) $tag['user_id']) === null) {
            throw new NotFoundException('NFC tag not found or disabled.');
        }

        return $tag;
    }

    public function shortUrl(string $token): string
    {
        return $this->baseUrl('/s/' . $token);
    }

    private function normalizePayload(int $userId, array $payload, bool $withDefaults = true): array
    {
        $data = [];
        $allowed = [
            'label',
            'action_type',
            'mode',
            'quick_action_id',
            'volume_ml',
            'drink_type_id',
            'container_id',
            'custom_url',
            'is_enabled',
        ];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $payload)) {
                $data[$field] = $payload[$field] === '' ? null : $payload[$field];
            }
        }

        if ($withDefaults) {
            $data += [
                'label'       => 'NFC tag',
                'action_type' => 'log_intake',
                'mode'        => 'confirmation_page',
                'is_enabled'  => 1,
            ];
        }

        if (isset($data['mode']) && ! in_array($data['mode'], self::MODES, true)) {
            throw new InvalidArgumentException('Invalid NFC scan mode.');
        }

        if (isset($data['volume_ml'])) {
            $data['volume_ml'] = $data['volume_ml'] === null ? null : max(1, (int) $data['volume_ml']);
        }

        OwnedReferences::assertOwned($userId, $data);
        $data['user_id'] = $userId;

        return $data;
    }

    private function generateToken(): string
    {
        $bytes = max(8, (int) (getenv('NFC_TOKEN_BYTES') ?: 12));

        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    private function validateTag(array $tag): void
    {
        if (($tag['mode'] ?? null) === 'custom_url_redirect' && ($tag['action_type'] ?? null) !== 'custom_url') {
            throw new InvalidArgumentException('action_type must be custom_url when mode is custom_url_redirect');
        }

        if (($tag['action_type'] ?? null) === 'custom_url') {
            $customUrl = isset($tag['custom_url']) ? trim((string) $tag['custom_url']) : '';
            if ($customUrl === '' || filter_var($customUrl, FILTER_VALIDATE_URL) === false) {
                throw new InvalidArgumentException('custom_url is required when action_type is custom_url');
            }
        }
    }

    private function mergeTag(array $existing, array $incoming): array
    {
        return array_merge($existing, $incoming);
    }

    private function publicTag(array $tag): array
    {
        unset($tag['token_hash']);
        $tag['short_path'] = '/s/{token}';
        $tag['token_available'] = false;

        return $tag;
    }

    private function baseUrl(string $path): string
    {
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: config('App')->baseURL), '/');

        return $baseUrl . '/' . ltrim($path, '/');
    }
}
