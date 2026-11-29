<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MailPoet
{
    private ?string $listId = null;

    public function enabled(): bool
    {
        return filled(config('services.mailpoet.url')) && filled(config('services.mailpoet.key'));
    }

    /**
     * Inscrit une adresse à la liste unique MailPoet via la passerelle WordPress.
     * send_confirmation_email et schedule_welcome_email restent à true (double opt-in respecté).
     */
    public function subscribe(string $email, ?string $firstName, ?string $lastName): void
    {
        $response = $this->post('/subscribers', [
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'lists' => [$this->listId()],
            'send_confirmation_email' => true,
            'schedule_welcome_email' => true,
        ]);

        if ($response->successful()) {
            return;
        }

        if ((int) $response->json('data.mailpoet_code') === 12) {
            Log::info("MailPoet : {$email} est déjà inscrit, synchronisation ignorée.");

            return;
        }

        throw new MailPoetApiException(
            sprintf(
                "HTTP %d : %s",
                $response->status(),
                $response->json('message') ?? 'erreur inconnue',
            ),
            (int) $response->json('data.mailpoet_code'),
        );
    }

    private function listId(): string
    {
        if ($this->listId !== null) {
            return $this->listId;
        }

        $response = $this->get('/lists');

        if (! $response->successful()) {
            throw new MailPoetApiException(sprintf(
                "GET /lists a échoué (HTTP %d) : %s",
                $response->status(),
                $response->json('message') ?? 'erreur inconnue',
            ));
        }

        $lists = collect($response->json() ?? [])
            ->reject(fn (array $list) => filled($list['deleted_at'] ?? null))
            ->values();

        if ($lists->isEmpty()) {
            throw new MailPoetApiException('Aucune liste MailPoet disponible sur le site WordPress.');
        }

        $this->listId = (string) $lists->first()['id'];

        return $this->listId;
    }

    private function get(string $path)
    {
        return Http::withHeaders($this->headers())
            ->acceptJson()
            ->get($this->base().$path);
    }

    private function post(string $path, array $payload)
    {
        return Http::withHeaders($this->headers())
            ->acceptJson()
            ->post($this->base().$path, $payload);
    }

    private function headers(): array
    {
        return ['X-MA-Key' => (string) config('services.mailpoet.key')];
    }

    private function base(): string
    {
        return rtrim((string) config('services.mailpoet.url'), '/').'/wp-json/miniadherent/v1';
    }
}
