<?php

namespace Tests\Feature;

use App\Jobs\SyncMailPoetSubscriber;
use App\Models\Member;
use App\Models\User;
use App\Services\MailPoet;
use App\Services\MailPoetApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MemberTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_authenticated_users_can_update_or_delete_members(): void
    {
        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->putJson("/api/members/{$member->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/members/{$member->id}")->assertUnauthorized();
    }

    public function test_guests_can_create_a_member_without_subscription_dates(): void
    {
        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'invite@exemple.org',
        ])->assertCreated()
            ->assertJsonPath('firstname', 'J**n')
            ->assertJsonPath('email', 'i****e@e*****e.org');

        $member = Member::query()->where('email', 'invite@exemple.org')->first();
        $this->assertNotNull($member);
        $this->assertNull($member->subscription_date);
        $this->assertNull($member->subscription_end);
    }

    public function test_search_is_resilient_to_swapped_identity_fields(): void
    {
        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'pseudo' => 'jojo', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        // Nom saisi dans le champ prénom et inversement.
        $this->getJson('/api/members?firstname=dupont')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?lastname=jean')->assertOk()->assertJsonCount(1);

        // Pseudo retrouvé quel que soit le champ de saisie.
        $this->getJson('/api/members?firstname=jojo')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?pseudo=jean')->assertOk()->assertJsonCount(1);

        // Ordre des mots inversé dans un même champ.
        $this->getJson('/api/members?firstname=Jean%20Dupont')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?firstname=Dupont%20Jean')->assertOk()->assertJsonCount(1);

        // Combinaison de champs : chaque terme doit correspondre.
        $this->getJson('/api/members?lastname=jean&firstname=dupont')->assertOk()->assertJsonCount(1);

        // Terme sans correspondance.
        $this->getJson('/api/members?firstname=inconnu')->assertOk()->assertJsonCount(0);
    }

    public function test_search_is_insensitive_to_accents_and_case(): void
    {
        Member::create(['morphy' => 'phy', 'firstname' => 'Élodie', 'lastname' => 'PÉRÈS', 'pseudo' => 'Némo', 'company' => 'Crèmerie Àngelina', 'email' => 'elodie@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        // Accents omis ou mal placés par le saisissant.
        $this->getJson('/api/members?firstname=elodie')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?lastname=peres')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?pseudo=nemo')->assertOk()->assertJsonCount(1);

        // Casse quelconque, avec ou sans accents.
        $this->getJson('/api/members?firstname=ÉLODIE')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?lastname=Pérès')->assertOk()->assertJsonCount(1);

        // Terme sans correspondance.
        $this->getJson('/api/members?firstname=dupont')->assertOk()->assertJsonCount(0);
    }

    public function test_search_matches_phonetic_variants(): void
    {
        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'PERREZ', 'email' => 'j.perrez@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);
        Member::create(['morphy' => 'phy', 'firstname' => 'Marie', 'lastname' => 'MARTIN', 'email' => 'm.martin@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);
        Member::create(['morphy' => 'phy', 'firstname' => 'Léo', 'lastname' => 'DUPONT', 'email' => 'l.dupont@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        // Orthographe correcte d'un nom mal orthographié en base (Perrez enregistré).
        $this->getJson('/api/members?lastname=peres')->assertOk()->assertJsonCount(1);

        // Variantes phonétiques : Dupond trouve Dupont, Martins trouve Martin.
        $this->getJson('/api/members?lastname=dupond')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/members?lastname=martins')->assertOk()->assertJsonCount(1);

        // Pas de fausse correspondance.
        $this->getJson('/api/members?lastname=bernard')->assertOk()->assertJsonCount(0);
    }

    public function test_guests_only_see_masked_results(): void
    {
        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'pseudo' => 'jojo', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        $this->getJson('/api/members?lastname=dupont')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.firstname', 'J**n')
            ->assertJsonPath('0.lastname', 'D****T')
            ->assertJsonPath('0.pseudo', 'j**o')
            ->assertJsonPath('0.email', 'j**n@e*****e.org')
            ->assertJsonPath('0.subscription_end', '2027-05-01');

        $this->getJson('/api/members')->assertOk()->assertJsonCount(0);

        $member = Member::query()->where('lastname', 'DUPONT')->first();
        $this->getJson("/api/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('email', 'j**n@e*****e.org');
    }

    public function test_the_self_registration_view_of_a_connected_user_only_sees_masked_results(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'pseudo' => 'jojo', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        $this->getJson('/api/members?lastname=dupont&mode=self')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.firstname', 'J**n')
            ->assertJsonPath('0.email', 'j**n@e*****e.org');

        $this->getJson('/api/members?mode=self')->assertOk()->assertJsonCount(0);

        $member = Member::query()->where('lastname', 'DUPONT')->first();
        $this->getJson("/api/members/{$member->id}?mode=self")
            ->assertOk()
            ->assertJsonPath('email', 'j**n@e*****e.org');

        $this->getJson('/api/members?lastname=dupont')
            ->assertOk()
            ->assertJsonPath('0.firstname', 'Jean');
    }

    public function test_a_new_member_with_an_email_is_subscribed_to_mailpoet(): void
    {
        $this->withMailPoetBridge();

        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'jean@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertCreated();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/wp-json/miniadherent/v1/subscribers')
            && $request['email'] === 'jean@exemple.org'
            && $request['first_name'] === 'Jean'
            && $request['last_name'] === 'DUPONT'
            && $request['lists'] === ['3']
            && $request['send_confirmation_email'] === true
            && $request['schedule_welcome_email'] === true);
    }

    public function test_a_member_known_only_by_pseudo_uses_it_as_first_name(): void
    {
        $this->withMailPoetBridge();

        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/members', [
            'morphy' => 'phy',
            'pseudo' => 'jojo',
            'email' => 'jojo@exemple.org',
        ])->assertCreated();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/wp-json/miniadherent/v1/subscribers')
            && $request['first_name'] === 'jojo'
            && $request['last_name'] === null);
    }

    public function test_newsletter_sync_is_disabled_without_bridge_configuration(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'jean@exemple.org',
        ])->assertCreated();

        Http::assertNothingSent();
    }

    public function test_only_an_email_change_resubscribes_to_mailpoet(): void
    {
        $this->withMailPoetBridge();

        $user = User::factory()->create();
        $this->actingAs($user);

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        $this->putJson("/api/members/{$member->id}", [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'nouveau@exemple.org',
            'subscription_date' => '2026-05-01',
        ])->assertOk();

        $this->putJson("/api/members/{$member->id}", [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'nouveau@exemple.org',
            'subscription_date' => '2026-05-01',
        ])->assertOk();

        Http::assertSentInOrder([
            fn ($request) => str_ends_with($request->url(), '/wp-json/miniadherent/v1/lists'),
            fn ($request) => str_ends_with($request->url(), '/wp-json/miniadherent/v1/subscribers')
                && $request['email'] === 'nouveau@exemple.org',
        ]);
        Http::assertSentCount(2);
    }

    public function test_the_mailpoet_sync_is_queued_not_run_inline(): void
    {
        Queue::fake();
        Http::fake();
        $this->withMailPoetConfig();

        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'jean@exemple.org',
        ])->assertCreated();

        Queue::assertPushed(SyncMailPoetSubscriber::class, fn (SyncMailPoetSubscriber $job) => $job->memberId === 1);
        Http::assertNothingSent();
    }

    public function test_the_mailpoet_job_ignores_already_subscribed_addresses(): void
    {
        $this->withMailPoetConfig();

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        Http::fake([
            'https://wp.exemple.org/wp-json/miniadherent/v1/lists' => Http::response([
                ['id' => '3', 'name' => 'Newsletter', 'deleted_at' => null],
            ]),
            'https://wp.exemple.org/wp-json/miniadherent/v1/subscribers' => Http::response([
                'code' => 'mailpoet_api_error',
                'message' => 'Another subscriber with the same email already exists.',
                'data' => ['status' => 400, 'mailpoet_code' => 12],
            ], 400),
        ]);

        (new SyncMailPoetSubscriber($member->id))->handle(new MailPoet());

        Http::assertSentCount(2);
    }

    public function test_the_mailpoet_job_throws_on_unexpected_failure_so_it_is_retried(): void
    {
        $this->withMailPoetConfig();

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        Http::fake([
            'https://wp.exemple.org/wp-json/miniadherent/v1/*' => Http::response('Service Unavailable', 503),
        ]);

        $this->expectException(MailPoetApiException::class);

        (new SyncMailPoetSubscriber($member->id))->handle(new MailPoet());
    }

    public function test_the_mailpoet_resync_command_queues_only_members_with_an_email(): void
    {
        Queue::fake();
        Http::fake();
        $this->withMailPoetConfig();

        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);
        Member::create(['morphy' => 'phy', 'pseudo' => 'jojo', 'subscription_date' => '2026-05-01', 'subscription_end' => '2027-05-01']);

        $this->artisan('mailpoet:sync')->assertSuccessful();

        Queue::assertPushed(SyncMailPoetSubscriber::class, 1);
        Queue::assertPushed(SyncMailPoetSubscriber::class, fn (SyncMailPoetSubscriber $job) => $job->memberId === 1);
        Http::assertNothingSent();
    }

    private function withMailPoetConfig(): void
    {
        config([
            'services.mailpoet.url' => 'https://wp.exemple.org',
            'services.mailpoet.key' => 'secret',
        ]);
    }

    private function withMailPoetBridge(): void
    {
        config([
            'services.mailpoet.url' => 'https://wp.exemple.org',
            'services.mailpoet.key' => 'secret',
        ]);

        Http::fake([
            'https://wp.exemple.org/wp-json/miniadherent/v1/lists' => Http::response([
                ['id' => '3', 'name' => 'Newsletter', 'deleted_at' => null],
            ]),
            'https://wp.exemple.org/wp-json/miniadherent/v1/subscribers' => Http::response(['id' => 42], 201),
        ]);
    }

    public function test_it_creates_a_physical_member_with_a_one_year_subscription(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'jean.dupont@exemple.org',
            'subscription_date' => '2026-03-15',
        ]);

        $response->assertCreated()
            ->assertJsonPath('lastname', 'DUPONT')
            ->assertJsonPath('subscription_end', '2027-03-15');

        $this->assertDatabaseHas('members', [
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'jean.dupont@exemple.org',
        ]);
        $this->assertSame('2027-03-15', Member::latest('id')->first()->subscription_end->toDateString());
    }

    public function test_it_requires_a_company_for_a_legal_entity(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/members', [
            'morphy' => 'mor',
            'subscription_date' => '2026-03-15',
        ])->assertJsonValidationErrors(['company']);

        $this->postJson('/api/members', [
            'morphy' => 'mor',
            'company' => 'Asso Exemple',
            'email' => 'contact@asso-exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertCreated();
    }

    public function test_it_requires_a_name_and_a_pseudo_or_both_for_a_physical_member(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'email' => 'anonyme@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertJsonValidationErrors(['firstname']);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'pseudo' => 'freenode42',
            'email' => 'freenode42@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertCreated()
            ->assertJsonPath('pseudo', 'freenode42');
    }

    public function test_email_is_optional(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'subscription_date' => '2026-03-15',
        ])->assertCreated()
            ->assertJsonPath('email', null);
    }

    public function test_created_at_matches_the_subscription_date_on_creation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'pseudo' => 'blendax',
            'email' => 'blendax@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertCreated();

        $member = Member::latest('id')->first();
        $this->assertSame('2026-03-15 00:00:00', $member->created_at->format('Y-m-d H:i:s'));
    }

    public function test_it_blocks_creation_when_a_pseudo_only_identity_already_exists(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Member::create(['morphy' => 'phy', 'pseudo' => 'blendax', 'email' => 'blendax@exemple.org', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'pseudo' => 'Blendax',
            'email' => 'autre@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertJsonValidationErrors(['pseudo'])
            ->assertJsonFragment(['Membre déjà existant (pseudo).']);

        $this->assertDatabaseCount('members', 1);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'pseudo' => 'Blendax',
            'subscription_date' => '2026-03-15',
        ])->assertCreated();
    }

    public function test_it_blocks_creation_when_the_email_already_exists(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Autre',
            'lastname' => 'Personne',
            'email' => 'Jean@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertJsonValidationErrors(['email'])
            ->assertJsonFragment(['Membre déjà existant (email).']);

        $this->assertDatabaseCount('members', 1);
    }

    public function test_update_ignores_the_current_member_for_duplicate_checks(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->putJson("/api/members/{$member->id}", [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'jean@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertOk();

        Member::create(['morphy' => 'phy', 'firstname' => 'Marie', 'lastname' => 'MARTIN', 'email' => 'marie@exemple.org', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->putJson("/api/members/{$member->id}", [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'marie@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertJsonValidationErrors(['email']);
    }

    public function test_the_exists_endpoint_reports_duplicates(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $member = Member::create(['morphy' => 'phy', 'pseudo' => 'blendax', 'email' => 'blendax@exemple.org', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->getJson('/api/members/exists?pseudo=Blendax&email=blendax@exemple.org')
            ->assertOk()
            ->assertJsonPath('pseudo_exists', true)
            ->assertJsonPath('email_exists', true);

        $this->getJson("/api/members/exists?pseudo=blendax&email=blendax@exemple.org&ignore={$member->id}")
            ->assertOk()
            ->assertJsonPath('pseudo_exists', false)
            ->assertJsonPath('email_exists', false);
    }

    public function test_it_rejects_future_subscription_dates_and_invalid_emails(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'not-an-email',
            'subscription_date' => now()->addDay()->toDateString(),
        ])->assertJsonValidationErrors(['email', 'subscription_date']);
    }

    public function test_search_filters_members_by_the_filled_fields(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);
        Member::create(['morphy' => 'phy', 'firstname' => 'Marie', 'lastname' => 'MARTIN', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);
        Member::create(['morphy' => 'mor', 'company' => 'Asso Exemple', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->getJson('/api/members?lastname=dupont')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.firstname', 'Jean');

        $this->getJson('/api/members?company=asso')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.company', 'Asso Exemple');
    }

    public function test_empty_search_lists_members_without_a_subscription_date(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Member::create(['morphy' => 'phy', 'firstname' => 'En', 'lastname' => 'ATTENTE', 'email' => 'en@exemple.org']);
        Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->getJson('/api/members')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.lastname', 'ATTENTE');
    }

    public function test_member_creation_has_an_independent_rate_limit_from_searches(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        for ($i = 0; $i < 15; $i++) {
            $this->getJson('/api/members')->assertOk();
        }

        $this->postJson('/api/members', [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'subscription_date' => '2026-03-15',
        ])->assertCreated();
    }

    public function test_search_is_limited_to_five_results(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        for ($i = 1; $i <= 6; $i++) {
            Member::create(['morphy' => 'phy', 'firstname' => "S{$i}", 'lastname' => 'HOMONYME', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);
        }

        $this->getJson('/api/members?lastname=homonyme')
            ->assertOk()
            ->assertJsonCount(5);
    }

    public function test_it_updates_a_member(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'subscription_date' => '2026-03-15', 'subscription_end' => '2027-03-14']);

        $this->putJson("/api/members/{$member->id}", [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'jean.dupont@exemple.org',
            'subscription_date' => '2026-03-15',
        ])->assertOk()
            ->assertJsonPath('email', 'jean.dupont@exemple.org');

        $this->assertDatabaseHas('members', ['id' => $member->id, 'email' => 'jean.dupont@exemple.org']);
    }

    public function test_renewal_extends_from_the_current_period(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT', 'email' => 'jean@exemple.org', 'subscription_date' => '2025-03-15', 'subscription_end' => '2026-12-31']);

        $this->putJson("/api/members/{$member->id}", [
            'morphy' => 'phy',
            'firstname' => 'Jean',
            'lastname' => 'DUPONT',
            'email' => 'jean@exemple.org',
            'subscription_date' => '2026-11-01',
            'renewal' => true,
        ])->assertOk()
            ->assertJsonPath('subscription_end', '2027-12-31');
    }

    public function test_it_deletes_a_member(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $member = Member::create(['morphy' => 'phy', 'firstname' => 'Jean', 'lastname' => 'DUPONT']);

        $this->deleteJson("/api/members/{$member->id}")->assertNoContent();

        $this->assertDatabaseMissing('members', ['id' => $member->id]);
    }
}
