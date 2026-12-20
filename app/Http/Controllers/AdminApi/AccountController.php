<?php

namespace App\Http\Controllers\AdminApi;

use App\Http\Controllers\Controller;
use App\Models\Instance;
use App\Services\InstanceManager;
use App\Support\Gamme;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API d'administration (contrat commun aux produits 01Solutions) : instances Dolibarr des clients
 * d'une gamme (01Resto…), activée par l'adresse /api/admin/<gamme>/... (middleware UseGamme).
 * Appelée uniquement par l'admin central, avec le jeton ADMIN_API_TOKEN.
 */
class AccountController extends Controller
{
    private const FILTERS = ['all', 'expiring', 'expired', 'suspended', 'unlimited'];

    public function __construct(private InstanceManager $manager) {}

    /** Description du produit : libellés, formules, durées, champs de formulaire. */
    public function meta()
    {
        return [
            'product' => ['key' => Gamme::current(), 'name' => Gamme::name(), 'desc' => config('dolisaas.gamme_desc'), 'account' => 'client', 'accounts' => 'clients'],
            'delete_warning' => 'L\'instance '.Gamme::name().' du client sera effacée : base de données (factures, produits, clients, caisse), utilisateurs et documents. Son adresse ne fonctionnera plus.',
            'plans' => collect(config('dolisaas.plans'))->map(fn ($p) => ['name' => $p['name'], 'tagline' => $p['tagline'] ?? ''])->all(),
            'trial_days' => (int) config('dolisaas.trial_days'),
            'trial_plan' => config('dolisaas.trial_plan'),
            'login_url' => null,
            // Dolibarr n'a pas le bandeau « Mon espace » : l'espace client l'ouvre dans un nouvel onglet
            'portal_new_tab' => true,
            'create_fields' => [
                ['key' => 'slug', 'label' => 'Sous-domaine (facultatif)', 'type' => 'text', 'required' => false, 'placeholder' => 'auto : à partir du nom', 'hint' => 'Adresse : <sous-domaine>.'.config('dolisaas.base_domain').'. Lettres minuscules, chiffres et tirets.'],
                ['key' => 'wilaya', 'label' => 'Wilaya / ville', 'type' => 'text', 'required' => false],
            ],
            'plan_fields' => [
                ['key' => 'name', 'label' => 'Nom affiché', 'type' => 'text', 'required' => true],
                ['key' => 'tagline', 'label' => 'Accroche', 'type' => 'text'],
                ['key' => 'max_users', 'label' => 'Utilisateurs Dolibarr max', 'type' => 'number', 'nullable' => true, 'placeholder' => 'illimité'],
                ['key' => 'modules_admin', 'label' => 'Peut activer d\'autres modules Dolibarr', 'type' => 'bool'],
            ],
            'setting_fields' => [
                ['key' => 'grace_days', 'label' => 'Jours d\'accès après l\'échéance', 'type' => 'number', 'min' => 0, 'max' => 30, 'hint' => 'Ensuite, l\'instance est bloquée (données conservées) jusqu\'au renouvellement.'],
            ],
        ];
    }

    public function index(Request $request)
    {
        $filter = in_array($request->query('f'), self::FILTERS, true) ? $request->query('f') : 'all';
        $today = now()->toDateString();
        $soon = now()->addDays(config('dolisaas.expiring_days', 7))->toDateString();

        $scopes = [
            'all' => fn ($q) => $q,
            'expiring' => fn ($q) => $q->where('is_active', true)->whereBetween('expires_at', [$today, $soon]),
            'expired' => fn ($q) => $q->where('is_active', true)->where('expires_at', '<', $today),
            'suspended' => fn ($q) => $q->where('is_active', false),
            'unlimited' => fn ($q) => $q->whereNull('expires_at'),
        ];
        $counts = collect($scopes)->map(fn ($scope) => $scope(Instance::ofGamme())->count());

        $page = Instance::ofGamme()
            ->tap($scopes[$filter])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', '%'.$request->q.'%')
                ->orWhere('slug', 'like', '%'.$request->q.'%')
                ->orWhere('email', 'like', '%'.$request->q.'%')
                ->orWhere('wilaya', 'like', '%'.$request->q.'%')))
            ->when(in_array($filter, ['expiring', 'expired'], true), fn ($q) => $q->orderBy('expires_at'), fn ($q) => $q->latest())
            ->paginate(30);

        return [
            'data' => $page->getCollection()->map(fn (Instance $i) => $this->present($i))->values(),
            'counts' => $counts,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'account_name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', 'unique:instances,slug', Rule::notIn(config('dolisaas.reserved'))],
            'wilaya' => ['nullable', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'plan' => ['required', Rule::in(array_keys(config('dolisaas.plans')))],
            'duration' => ['required', Rule::in(['trial', '1', '3', '6', '12', 'unlimited'])],
        ], [
            'slug.regex' => 'Sous-domaine : lettres minuscules, chiffres et tirets seulement.',
            'slug.unique' => 'Ce sous-domaine est déjà pris.',
            'slug.not_in' => 'Ce sous-domaine est réservé.',
        ], ['account_name' => 'nom de l\'entreprise', 'name' => 'nom du gérant', 'duration' => 'durée', 'slug' => 'sous-domaine']);

        try {
            [$instance, $password] = $this->manager->create([
                'name' => $data['account_name'],
                'slug' => $data['slug'] ?? null,
                'owner_name' => $data['name'],
                'email' => $data['email'],
                'whatsapp' => WhatsApp::normalize($data['whatsapp'] ?? null),
                'wilaya' => $data['wilaya'] ?? null,
                'plan' => $data['plan'],
                'expires_at' => $this->expiry($data['duration']),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'Création de l\'instance impossible : '.$e->getMessage()], 422);
        }

        return response()->json(['account' => $this->present($instance), 'credentials' => $this->credentials($instance, $password)], 201);
    }

    /** Un seul compte (espace client 01Solutions : cartes « Mes produits »). */
    public function show(Instance $instance)
    {
        return ['account' => $this->present($instance)];
    }

    public function update(Request $request, Instance $instance)
    {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_keys(config('dolisaas.plans')))],
            'expires_at' => ['nullable', 'date'],
            'is_active' => ['required', 'boolean'],
        ]);
        $instance->update([
            'plan' => $data['plan'],
            'expires_at' => $data['expires_at'] ?? null,
            'is_active' => (bool) $data['is_active'],
        ]);
        $this->manager->writeStatus($instance);

        return ['account' => $this->present($instance->fresh()), 'message' => "« {$instance->name} » mis à jour."];
    }

    /** Prolonge de N mois à partir de l'échéance actuelle (ou d'aujourd'hui si déjà expiré). */
    public function extend(Request $request, Instance $instance)
    {
        $months = (int) $request->validate(['months' => ['required', Rule::in(['1', '3', '6', '12', 1, 3, 6, 12])]])['months'];
        $from = $instance->expires_at && $instance->expires_at->isFuture() ? $instance->expires_at->copy() : now();
        $instance->update(['expires_at' => $from->addMonths($months)->toDateString(), 'last_reminder' => null]);
        $this->manager->writeStatus($instance);

        return ['account' => $this->present($instance->fresh()), 'message' => "« {$instance->name} » prolongé jusqu'au {$instance->expires_at->format('d/m/Y')}."];
    }

    public function resetPassword(Instance $instance)
    {
        $password = $this->manager->resetAdminPassword($instance);

        return ['credentials' => $this->credentials($instance, $password), 'message' => "Nouveau mot de passe administrateur pour « {$instance->name} »."];
    }

    /** Lien de connexion à usage unique (2 minutes) dans l'instance, en administrateur. */
    public function impersonate(Instance $instance)
    {
        return ['url' => $this->manager->ssoUrl($instance)];
    }

    public function destroy(Request $request, Instance $instance)
    {
        $request->validate(['confirm' => ['required', Rule::in([$instance->slug])]], [
            'confirm.in' => 'Saisissez exactement le sous-domaine de l\'instance pour confirmer.',
            'confirm.required' => 'Saisissez le sous-domaine de l\'instance pour confirmer.',
        ]);

        $name = $instance->name;
        $this->manager->destroy($instance);

        return ['message' => "« {$name} » supprimée : base de données, utilisateurs et documents effacés."];
    }

    /** Fiche commune à tous les produits. */
    private function present(Instance $i): array
    {
        $status = match (true) {
            ! $i->is_active => 'suspended',
            $i->isExpired() => 'expired',
            $i->expiresSoon() => 'expiring',
            default => 'active',
        };
        $m = $this->manager->metrics($i);
        $blocked = $i->blockedFrom();

        return [
            'id' => $i->id,
            'name' => $i->name,
            'slug' => $i->slug,
            'owner' => ['name' => $i->owner_name, 'email' => $i->email],
            'whatsapp' => $i->whatsapp,
            'location' => $i->wilaya,
            'plan' => $i->plan,
            'plan_name' => $i->planName(),
            'active_plan_name' => $i->planName(),
            'expires_at' => $i->expires_at?->toDateString(),
            'days_left' => $i->daysLeft(),
            'is_active' => $i->is_active,
            'status' => $status,
            'expired_note' => $status === 'expired' ? ($blocked && $blocked->isPast() ? 'instance bloquée' : 'bloquée le '.$blocked?->format('d/m/Y')) : null,
            'public_url' => $i->url(),
            'metrics' => [
                ['label' => 'Utilisateurs', 'value' => $m['users'] === null ? '—' : $m['users'].(($max = $i->planConfig()['max_users'] ?? null) ? ' / '.$max : '')],
                ['label' => 'Factures 30 j', 'value' => $m['invoices_30'] ?? '—'],
            ],
            'created_at' => $i->created_at?->toDateString(),
        ];
    }

    private function expiry(string $duration): ?string
    {
        return match ($duration) {
            'unlimited' => null,
            'trial' => now()->addDays(config('dolisaas.trial_days'))->toDateString(),
            default => now()->addMonths((int) $duration)->toDateString(),
        };
    }

    private function credentials(Instance $i, string $password): array
    {
        return [
            'account' => $i->name,
            'whatsapp' => $i->whatsapp,
            'login' => $i->url(),
            'email' => $i->admin_login,
            'password' => $password,
        ];
    }
}
