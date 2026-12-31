<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\TenantBlock;
use App\Models\TenantPayment;
use App\Models\User;
use App\Services\TenantEraser;
use App\Services\TenantProvisioner;
use App\Support\Features;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ClientController extends Controller
{
    private const PER_PAGE = 20;
    private const HISTORY = 8;

    /** cPanel er nijer subdomain, client ke dewa jabe na */
    private const RESERVED = ['www', 'mail', 'ftp', 'cpanel', 'webmail', 'webdisk', 'whm', 'cpcontacts', 'cpcalendars', 'autoconfig', 'autodiscover', 'main'];

    public function index(Request $request)
    {
        $today = now()->toDateString();
        $f = [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
            'plan' => (int) $request->query('plan') ?: '',
            'status' => in_array($request->query('status'), ['live', 'expired', 'suspended', 'expiring'], true) ? $request->query('status') : '',
        ];
        $like = addcslashes($f['search'], '%_\\') . '%';   // shuru theke mile, tai index kaje lage

        $page = Tenant::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)
                ->orWhere('domain', 'like', $like)->orWhere('slug', 'like', $like)->orWhere('owner_phone', 'like', $like)))
            ->when($f['plan'], fn ($q) => $q->where('plan_id', $f['plan']))
            ->when($f['status'] === 'suspended', fn ($q) => $q->where('status', 'suspended'))
            ->when($f['status'] === 'live', fn ($q) => $q->where('status', 'active')->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>=', $today)))
            ->when($f['status'] === 'expired', fn ($q) => $q->where('status', 'active')->where('expires_at', '<', $today))
            ->when($f['status'] === 'expiring', fn ($q) => $q->where('status', 'active')->whereBetween('expires_at', [$today, now()->addDays(10)->toDateString()]))
            ->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString();

        $ids = $page->getCollection()->pluck('id');
        $grounds = DB::table('grounds')->whereIn('tenant_id', $ids)->selectRaw('tenant_id, COUNT(*) c')->groupBy('tenant_id')->pluck('c', 'tenant_id');
        $plans = Plan::cached();

        return Inertia::render('Super/Clients', [
            'filters' => $f,
            'plans' => Plan::orderBy('price_monthly')->orderBy('id')->get(['id', 'name', 'price_monthly', 'price_yearly', 'features', 'is_active']),
            'features' => collect(Features::ALL)->map(fn ($f, $key) => ['key' => $key, 'label' => $f[0]])->values(),
            'blockReasons' => Tenant::BLOCK_REASONS,
            'baseDomain' => config('app.tenant_domain'),
            'serverIp' => config('app.server_ip') ?: request()->server('SERVER_ADDR'),
            'clients' => $page->through(fn ($t) => $t->only(['id', 'name', 'slug', 'domain', 'plan_id', 'status', 'owner_name', 'owner_email', 'owner_phone', 'note', 'discount_type', 'discount_value']) + [
                'extra_features' => $t->extra_features ?? [],
                'plan' => $plans[$t->plan_id]['name'] ?? '',
                'state' => $t->status === 'suspended' ? 'suspended' : ($t->isLive() ? 'live' : 'expired'),
                'block' => $t->isBlocked() ? [
                    'reason' => Tenant::BLOCK_REASONS[$t->block_reason] ?? '',
                    'message' => $t->block_message,
                    'since' => $t->blocked_at?->format('d M Y, g:i A'),
                ] : null,
                'expires' => $t->expires_at?->format('d M Y'),
                'expires_at' => $t->expires_at?->toDateString(),
                'grounds' => (int) ($grounds[$t->id] ?? 0),
                'url' => $t->url(),
                'login_url' => $t->url() . '/' . ltrim((string) config('app.admin_login_path'), '/'),
                'is_main' => (int) $t->id === Tenancy::DEFAULT_ID,
            ]),
        ]);
    }

    /** Bondho plan notun kore dewa jay na; je client er age theke ache tar thake */
    private function planRules(?Tenant $tenant = null): array
    {
        return ['required', 'integer', Rule::exists('plans', 'id')->where(fn ($q) => $q
            ->where(fn ($w) => $w->where('is_active', true)->orWhere('id', (int) $tenant?->plan_id)))];
    }

    private function rules(?Tenant $tenant = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:50', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', Rule::notIn(self::RESERVED), Rule::unique('tenants', 'slug')->ignore($tenant?->id),
                Rule::unique('tenant_old_slugs', 'slug')->where(fn ($q) => $q->where('tenant_id', '!=', (int) $tenant?->id))],
            'domain' => ['nullable', 'string', 'max:190', 'regex:/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', Rule::unique('tenants', 'domain')->ignore($tenant?->id),
                function ($attr, $value, $fail) {
                    $base = config('app.tenant_domain');
                    if ($value === $base || str_ends_with($value, '.' . $base)) {
                        $fail('Use the client\'s own domain here.');
                    }
                }],
            'plan_id' => $this->planRules($tenant),
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:500'],
            // plan er baire shudhu ei client er jonno
            'extra_features' => ['sometimes', 'array'],
            'extra_features.*' => [Rule::in(array_keys(Features::ALL))],
            'discount_type' => ['sometimes', 'nullable', Rule::in(['percent', 'fixed'])],
            'discount_value' => ['sometimes', 'nullable', 'numeric', 'min:0', request()->input('discount_type') === 'percent' ? 'max:100' : 'max:10000000'],
        ];
    }

    /** "https://www.Client.com/" -> "client.com" */
    private function cleanInput(Request $request): void
    {
        $domain = preg_replace(['#^https?://#', '#/.*$#', '#^www\.#'], '', Str::lower(trim((string) $request->input('domain'))));
        $request->merge(['domain' => $domain ?: null, 'slug' => Str::lower(trim((string) $request->input('slug'))) ?: null]);
    }

    public function store(Request $request)
    {
        $this->cleanInput($request);
        $data = $request->validate($this->rules() + [
            'owner_email' => ['required', 'lowercase', 'email', 'max:190'],
            'password' => ['required', 'string', Password::min(10)->mixedCase()->numbers()],
        ], $this->messages());
        $password = $data['password'];
        unset($data['password']);
        $data = $this->cleanDeal($data);
        $data['slug'] = $data['slug'] ?? $this->freeSlug($data['name']);
        TenantProvisioner::create($data, $password);

        return redirect()->route('super.clients.index')->with('success', $data['name'] . ' is ready.');
    }

    private function freeSlug(string $name): string
    {
        $base = trim(mb_substr(Str::slug($name), 0, 40), '-') ?: 'client';
        $slug = $base;
        while (in_array($slug, self::RESERVED, true) || Tenant::where('slug', $slug)->exists() || DB::table('tenant_old_slugs')->where('slug', $slug)->exists()) {
            $slug = $base . '-' . Str::lower(Str::random(4));
        }

        return $slug;
    }

    public function update(Request $request, Tenant $client)
    {
        $this->cleanInput($request);
        $main = (int) $client->id === Tenancy::DEFAULT_ID;
        // main site er slug 'main' reserved, ar ta bodlano jay na
        $data = $request->validate(array_diff_key($this->rules($client), $main ? ['slug' => 1] : []), $this->messages());
        $slug = $main ? $client->slug : ($data['slug'] ?? $client->slug);
        unset($data['slug']);
        $data = $this->cleanDeal($data);
        $oldName = $client->name;
        if ($main) {
            $data['domain'] = null;
            $data['expires_at'] = null;
        }
        DB::transaction(function () use ($client, $data, $slug) {
            $client->changeSlug($slug);
            $client->update($data);
        });
        $this->syncSiteName($client, $oldName);

        return back()->with('success', $client->name . ' saved.');
    }

    /** Khali extra / discount = null */
    private function cleanDeal(array $data): array
    {
        if (array_key_exists('extra_features', $data)) {
            $data['extra_features'] = array_values(array_unique($data['extra_features'])) ?: null;
        }
        if (array_key_exists('discount_value', $data) && (empty($data['discount_type']) || ! (float) $data['discount_value'])) {
            $data['discount_type'] = $data['discount_value'] = null;
        }

        return $data;
    }

    private function messages(): array
    {
        return [
            'slug.unique' => 'This link is already used by another client.',
            'slug.not_in' => 'This link cannot be used. Choose another one.',
            'slug.regex' => 'Use only small English letters, numbers and - in the link.',
        ];
    }

    /** Website er naam o bodlay, jodi client nije alada naam na diye thake */
    private function syncSiteName(Tenant $client, string $oldName): void
    {
        if ($client->name === $oldName) {
            return;
        }
        Tenancy::run($client, function () use ($client, $oldName) {
            if (trim((string) Setting::get('site_name', $oldName)) === $oldName) {
                Setting::set('site_name', $client->name);
            }
        });
    }

    /** Block: website ar panel dutoi bondho. Client er data muche jay na. */
    public function block(Request $request, Tenant $client)
    {
        abort_if((int) $client->id === Tenancy::DEFAULT_ID, 422, 'The main site cannot be blocked.');
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(Tenant::BLOCK_REASONS))],
            'message' => ['nullable', 'string', 'max:300'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        DB::transaction(function () use ($client, $data) {
            $t = Tenant::whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($t->isBlocked()) {
                throw ValidationException::withMessages(['reason' => 'This client is already blocked.']);
            }
            $t->block($data['reason'], $data['message'] ?? null, $data['note'] ?? null, $this->me());
        });

        return back()->with('success', $client->name . ' is blocked.');
    }

    public function unblock(Tenant $client)
    {
        DB::transaction(function () use ($client) {
            $t = Tenant::whereKey($client->id)->lockForUpdate()->firstOrFail();
            if ($t->isBlocked()) {
                $t->unblock($this->me());
            }
        });

        return back()->with('success', $client->name . ' is unblocked.');
    }

    /** Chirotore delete: naam likhte hoy + super admin er password lage */
    public function destroy(Request $request, Tenant $client)
    {
        abort_if((int) $client->id === Tenancy::DEFAULT_ID, 422, 'The main site cannot be deleted.');
        $data = $request->validate(['confirm_name' => ['required', 'string'], 'current_password' => ['required', 'string']]);
        if (trim($data['confirm_name']) !== trim($client->name)) {
            throw ValidationException::withMessages(['confirm_name' => 'The name does not match.']);
        }
        if (! Hash::check($data['current_password'], Auth::guard('super')->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'The password is not correct.']);
        }

        @set_time_limit(120);
        $domain = $client->domain;
        TenantEraser::erase($client);

        return redirect()->route('super.clients.index')->with('success', $client->name . ' is deleted.' . ($domain ? ' Now remove ' . $domain . ' from cPanel too.' : ''));
    }

    /** Block history (backend pagination) */
    public function blocks(Tenant $client)
    {
        return response()->json(TenantBlock::where('tenant_id', $client->id)->orderByDesc('id')->paginate(self::HISTORY)->through(fn ($b) => [
            'id' => $b->id, 'reason' => Tenant::BLOCK_REASONS[$b->reason] ?? $b->reason, 'message' => $b->message, 'note' => $b->note,
            'from' => $b->blocked_at?->format('d M Y, g:i A'), 'by' => $b->blocked_by,
            'to' => $b->unblocked_at?->format('d M Y, g:i A'), 'to_by' => $b->unblocked_by,
        ]));
    }

    private function me(): ?string
    {
        return Auth::guard('super')->user()?->name;
    }

    public function renew(Request $request, Tenant $client)
    {
        abort_if((int) $client->id === Tenancy::DEFAULT_ID, 422, 'The main site has no expiry.');
        $data = $request->validate([
            'plan_id' => $this->planRules($client),
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'method' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $blocked = DB::transaction(function () use ($client, $data) {
            $t = Tenant::whereKey($client->id)->lockForUpdate()->first();
            // meyad baki thakle tar por theke, na hole aj theke
            $from = $t->expires_at && $t->expires_at->isFuture() ? $t->expires_at : Carbon::today();
            $until = $from->copy()->addMonthsNoOverflow((int) $data['months']);
            $t->update(['plan_id' => $data['plan_id'], 'expires_at' => $until]);
            TenantPayment::create($data + ['tenant_id' => $t->id, 'expires_at' => $until]);
            // taka baki chhilo bole block: taka pele nijei khule. Onno karon e block hole super admin nije khulbe.
            if ($t->isBlocked() && in_array($t->block_reason, [null, 'payment'], true)) {
                $t->unblock($this->me());
            }

            return $t->isBlocked();
        });

        return back()->with('success', $client->name . ' renewed.' . ($blocked ? ' It is still blocked for another reason.' : ''));
    }

    public function payments(Tenant $client)
    {
        $plans = Plan::cached();

        return response()->json(TenantPayment::where('tenant_id', $client->id)->orderByDesc('id')->paginate(self::HISTORY)->through(fn ($p) => [
            'id' => $p->id, 'date' => $p->created_at->format('d M Y'), 'plan' => $plans[$p->plan_id]['name'] ?? '', 'months' => $p->months,
            'amount' => $p->amount, 'method' => $p->method, 'until' => $p->expires_at?->format('d M Y'),
        ]));
    }

    /** Client password vule gele notun password */
    public function password(Request $request, Tenant $client)
    {
        $data = $request->validate(['password' => ['required', 'string', Password::min(10)->mixedCase()->numbers()]]);
        $email = Tenancy::run($client, function () use ($data) {
            $user = User::where('role', 'admin')->orderBy('id')->firstOrFail();
            $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();

            return $user->email;
        });

        return back()->with('success', 'New password saved for ' . $email . '.');
    }

    /** Client er admin panel khola (support / setup er jonno) */
    public function open(Request $request, Tenant $client)
    {
        $user = Tenancy::run($client, fn () => User::where('role', 'admin')->orderBy('id')->first());
        if (! $user) {
            throw ValidationException::withMessages(['client' => 'This client has no admin user.']);
        }
        Auth::guard('web')->login($user);
        $request->session()->put('tenant_view', (int) $client->id);

        return Inertia::location('/dashboard');
    }

    public function leave(Request $request)
    {
        abort_unless(Auth::guard('super')->check(), 404);
        Auth::guard('web')->logout();
        $request->session()->forget('tenant_view');

        return redirect()->route('super.clients.index');
    }
}
