<?php
/**
 * Plugin Name: MiniAdherent – passerelle MailPoet
 * Description: Expose l'API PHP officielle de MailPoet (getLists, addSubscriber) via une route REST
 *              sécurisée par clé, pour la synchronisation des adhérents MiniAdherent.
 * Version:     1.0.0
 *
 * Installation :
 *   1. Copier ce fichier dans wp-content/mu-plugins/ sur le site WordPress où MailPoet est actif.
 *   2. Remplacer la clé ci-dessous (ou définir MINIADHERENT_MAILPOET_KEY dans wp-config.php) par une
 *      valeur longue et aléatoire.
 *   3. Reporter cette même clé dans MAILPOET_BRIDGE_KEY côté MiniAdherent (.env).
 */

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('MINIADHERENT_MAILPOET_KEY')) {
    define('MINIADHERENT_MAILPOET_KEY', 'changez-moi');
}

add_action('rest_api_init', function () {
    register_rest_route('miniadherent/v1', '/lists', [
        'methods'             => 'GET',
        'permission_callback' => 'miniadherent_mailpoet_check_key',
        'callback'            => 'miniadherent_mailpoet_lists',
    ]);

    register_rest_route('miniadherent/v1', '/subscribers', [
        'methods'             => 'POST',
        'permission_callback' => 'miniadherent_mailpoet_check_key',
        'callback'            => 'miniadherent_mailpoet_subscribe',
        'args'                => [
            'email'                   => [
                'required' => true,
                'type'     => 'string',
                'format'   => 'email',
            ],
            'first_name'              => [
                'required' => false,
                'type'     => ['string', 'null'],
            ],
            'last_name'               => [
                'required' => false,
                'type'     => ['string', 'null'],
            ],
            'lists'                   => [
                'required' => false,
                'type'     => 'array',
                'items'    => ['type' => 'integer'],
            ],
            'send_confirmation_email' => [
                'required' => false,
                'type'     => 'boolean',
                'default'  => true,
            ],
            'schedule_welcome_email'  => [
                'required' => false,
                'type'     => 'boolean',
                'default'  => true,
            ],
        ],
    ]);
});

function miniadherent_mailpoet_check_key(): bool
{
    $key = $_SERVER['HTTP_X_MA_KEY'] ?? '';

    return is_string($key) && $key !== ''
        && hash_equals(MINIADHERENT_MAILPOET_KEY, $key);
}

function miniadherent_mailpoet_api(): \MailPoet\API\MP\v1\API
{
    if (! class_exists(\MailPoet\API\API::class)) {
        throw new RuntimeException("Le plugin MailPoet n'est pas actif sur ce site.");
    }

    // API::MP('v1') renvoie MailPoet\API\MP\v1\API (qui n'étend pas MailPoet\API\API).
    return \MailPoet\API\API::MP('v1');
}

function miniadherent_mailpoet_lists(): array|WP_Error
{
    try {
        $lists = miniadherent_mailpoet_api()->getLists();
    } catch (\Throwable $e) {
        return new WP_Error('mailpoet_error', $e->getMessage(), ['status' => 500]);
    }

    return array_values(array_filter($lists, static fn (array $list): bool => $list['deleted_at'] === null));
}

function miniadherent_mailpoet_subscribe(WP_REST_Request $request): array|WP_Error
{
    $subscriber = [
        'email'      => (string) $request->get_param('email'),
        'first_name' => $request->get_param('first_name'),
        'last_name'  => $request->get_param('last_name'),
    ];

    $list_ids = array_map('intval', (array) $request->get_param('lists'));

    $options = [
        'send_confirmation_email' => (bool) $request->get_param('send_confirmation_email'),
        'schedule_welcome_email'  => (bool) $request->get_param('schedule_welcome_email'),
    ];

    try {
        return miniadherent_mailpoet_api()->addSubscriber($subscriber, $list_ids, $options);
    } catch (\MailPoet\API\MP\v1\APIException $e) {
        return new WP_Error(
            'mailpoet_api_error',
            $e->getMessage(),
            ['status' => 400, 'mailpoet_code' => $e->getCode()],
        );
    } catch (\Throwable $e) {
        return new WP_Error('mailpoet_error', $e->getMessage(), ['status' => 500]);
    }
}
