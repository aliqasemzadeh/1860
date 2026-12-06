<?php

namespace App\Livewire\Panel\Administrator\SettingManagement\Option;

use App\Enums\SocialNetworkEnum;
use App\Jobs\Notification\SendBaleMessageJob;
use App\Livewire\Forms\BaleSettingForm;
use App\Livewire\Forms\ContactSettingForm;
use App\Livewire\Forms\GeneralSettingForm;
use App\Livewire\Forms\MaintenanceSettingForm;
use App\Livewire\Forms\PaymentSettingForm;
use App\Livewire\Forms\SocialSettingForm;
use App\Livewire\Forms\SmsSettingForm;
use App\Services\Shop\PaymentGatewayService;
use App\Settings\BaleSettings;
use App\Settings\ContactSettings;
use App\Settings\GeneralSettings;
use App\Settings\MaintenanceSettings;
use App\Settings\PaymentSettings;
use App\Settings\SmsSettings;
use App\Settings\SocialSettings;
use Flux\Flux;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use WithFileUploads;

    public GeneralSettingForm $generalForm;

    public ContactSettingForm $contactForm;

    public SocialSettingForm $socialForm;

    public MaintenanceSettingForm $maintenanceForm;

    public SmsSettingForm $smsForm;

    public BaleSettingForm $baleForm;

    public PaymentSettingForm $paymentForm;

    public string $tab = 'general';

    public function mount(
        GeneralSettings $general,
        ContactSettings $contact,
        SocialSettings $social,
        MaintenanceSettings $maintenance,
        SmsSettings $sms,
        BaleSettings $bale,
        PaymentGatewayService $paymentGateways,
    ): void {
        $this->authorize('administrator_setting_option_index');

        $this->generalForm->fill([
            'title' => $general->title,
            'description' => $general->description,
            'keywords' => $general->keywords,
            'favicon_path' => $general->favicon_path,
            'logo_path' => $general->logo_path,
        ]);

        $this->contactForm->fill([
            'address' => $contact->address,
            'mobile' => $contact->mobile,
            'phone' => $contact->phone,
            'email' => $contact->email,
        ]);

        $this->socialForm->links = array_merge(
            array_fill_keys(SocialNetworkEnum::values(), null),
            $social->links,
        );

        $this->maintenanceForm->fill([
            'message' => $maintenance->message,
            'secret' => $maintenance->secret,
            'retry' => $maintenance->retry,
            'refresh' => $maintenance->refresh,
        ]);

        $this->smsForm->fill([
            'token' => $sms->token,
            'gateway' => $sms->gateway,
        ]);

        $this->baleForm->fill([
            'bot_username' => $bale->bot_username,
            'bot_token' => $bale->bot_token,
            'chat_id' => $bale->chat_id,
        ]);

        $this->fillPaymentForm($paymentGateways);
    }

    /**
     * @return list<SocialNetworkEnum>
     */
    #[Computed]
    public function networks(): array
    {
        return SocialNetworkEnum::cases();
    }

    #[Computed]
    public function isDown(): bool
    {
        return app()->isDownForMaintenance();
    }

    /**
     * @return array<string, array{
     *     label: string,
     *     logo_url: ?string,
     *     enabled: bool,
     *     is_installment: bool,
     *     credential_fields: array<string, mixed>
     * }>
     */
    #[Computed]
    public function paymentGatewayMeta(): array
    {
        $service = app(PaymentGatewayService::class);

        return collect($service->sortedForAdmin())
            ->map(fn (array $gateway, string $driver): array => [
                'label' => $gateway['label'],
                'logo_url' => $gateway['logo_url'],
                'enabled' => $gateway['enabled'],
                'is_installment' => $gateway['is_installment'],
                'credential_fields' => $service->editableFields($driver),
            ])
            ->all();
    }

    #[Computed]
    public function bypassUrl(): ?string
    {
        if (! $this->isDown) {
            return null;
        }

        $secret = app()->maintenanceMode()->data()['secret'] ?? null;

        return $secret ? rtrim((string) config('app.url'), '/').'/'.$secret : null;
    }

    public function saveGeneral(GeneralSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->generalForm->validate();

        $settings->title = $this->generalForm->title;
        $settings->description = (string) $this->generalForm->description;
        $settings->keywords = (string) $this->generalForm->keywords;

        if ($this->generalForm->favicon) {
            $settings->favicon_path = $this->storeUpload(
                $this->generalForm->favicon,
                'favicon',
                $settings->favicon_path,
            );
        }

        if ($this->generalForm->logo) {
            $settings->logo_path = $this->storeUpload(
                $this->generalForm->logo,
                'logo',
                $settings->logo_path,
            );
        }

        $settings->save();

        $this->generalForm->favicon_path = $settings->favicon_path;
        $this->generalForm->logo_path = $settings->logo_path;
        $this->generalForm->reset(['favicon', 'logo']);

        Flux::toast(__('general.settings_updated'));
    }

    public function removeLogo(GeneralSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        if ($settings->logo_path) {
            Storage::disk('public')->delete($settings->logo_path);
            $settings->logo_path = null;
            $settings->save();
        }

        $this->generalForm->logo_path = null;
        Flux::toast(__('general.file_removed'));
    }

    public function removeFavicon(GeneralSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        if ($settings->favicon_path) {
            Storage::disk('public')->delete($settings->favicon_path);
            $settings->favicon_path = null;
            $settings->save();
        }

        $this->generalForm->favicon_path = null;
        Flux::toast(__('general.file_removed'));
    }

    public function saveContact(ContactSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->contactForm->validate();

        $settings->address = $this->contactForm->address;
        $settings->mobile = $this->contactForm->mobile;
        $settings->phone = $this->contactForm->phone;
        $settings->email = $this->contactForm->email;
        $settings->save();

        Flux::toast(__('general.settings_updated'));
    }

    public function saveSocial(SocialSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->socialForm->validate();

        $settings->links = array_map(
            fn (?string $url) => filled($url) ? $url : null,
            $this->socialForm->links,
        );
        $settings->save();

        Flux::toast(__('general.settings_updated'));
    }

    public function saveMaintenance(MaintenanceSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->maintenanceForm->validate();

        $settings->message = $this->maintenanceForm->message;
        $settings->secret = $this->maintenanceForm->secret;
        $settings->retry = $this->maintenanceForm->retry;
        $settings->refresh = $this->maintenanceForm->refresh;
        $settings->save();

        Flux::toast(__('general.settings_updated'));
    }

    public function saveSms(SmsSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->smsForm->validate();

        $settings->token = $this->smsForm->token;
        $settings->gateway = $this->smsForm->gateway;
        $settings->save();

        Flux::toast(__('general.settings_updated'));
    }

    public function saveBale(BaleSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->baleForm->validate();

        $settings->bot_username = $this->baleForm->bot_username;
        $settings->bot_token = $this->baleForm->bot_token;
        $settings->chat_id = $this->baleForm->chat_id;
        $settings->save();

        Flux::toast(__('general.settings_updated'));
    }

    public function savePaymentGateway(string $driver, PaymentSettings $settings, PaymentGatewayService $paymentGateways): void
    {
        $this->authorize('administrator_setting_option_update');

        if (! array_key_exists($driver, $this->paymentForm->gateways)) {
            return;
        }

        $this->validate([
            "paymentForm.gateways.{$driver}.enabled" => ['boolean'],
            "paymentForm.gateways.{$driver}.is_installment" => ['boolean'],
            "paymentForm.gateways.{$driver}.fee_percent" => ['nullable', 'numeric', 'min:0', 'max:100'],
            "paymentForm.gateways.{$driver}.display_name" => ['nullable', 'string', 'max:255'],
            "paymentForm.gateways.{$driver}.logo" => ['nullable', 'image', 'max:2048'],
            "paymentForm.gateways.{$driver}.credentials" => ['nullable', 'array'],
        ]);

        $gateway = $this->paymentForm->gateways[$driver];
        $gateways = $settings->gateways;
        $existing = $gateways[$driver] ?? $paymentGateways->defaultGateway($driver);
        $logoPath = $gateway['logo_path'] ?? ($existing['logo_path'] ?? null);

        if (! empty($gateway['logo'])) {
            $logoPath = $this->storeUpload(
                $gateway['logo'],
                'payment-gateway-'.$driver,
                $logoPath,
            );
        }

        $allowedCredentialKeys = array_keys($paymentGateways->editableFields($driver));
        $credentials = [];

        foreach ($allowedCredentialKeys as $key) {
            $credentials[$key] = $gateway['credentials'][$key] ?? '';
        }

        $gateways[$driver] = [
            'enabled' => (bool) ($gateway['enabled'] ?? false),
            'fee_percent' => (float) ($gateway['fee_percent'] ?? 0),
            'is_installment' => (bool) ($gateway['is_installment'] ?? false),
            'logo_path' => $logoPath,
            'display_name' => filled($gateway['display_name'] ?? null) ? (string) $gateway['display_name'] : null,
            'credentials' => $credentials,
        ];

        $settings->gateways = $gateways;
        $settings->save();

        $this->fillPaymentForm($paymentGateways);
        unset($this->paymentGatewayMeta);

        Flux::toast(__('general.settings_updated'));
    }

    public function removePaymentGatewayLogo(string $driver, PaymentSettings $settings, PaymentGatewayService $paymentGateways): void
    {
        $this->authorize('administrator_setting_option_update');

        $gateways = $settings->gateways;

        if (! isset($gateways[$driver])) {
            return;
        }

        if (! empty($gateways[$driver]['logo_path'])) {
            Storage::disk('public')->delete($gateways[$driver]['logo_path']);
            $gateways[$driver]['logo_path'] = null;
            $settings->gateways = $gateways;
            $settings->save();
        }

        $this->fillPaymentForm($paymentGateways);
        unset($this->paymentGatewayMeta);

        Flux::toast(__('general.file_removed'));
    }

    protected function fillPaymentForm(PaymentGatewayService $paymentGateways): void
    {
        $this->paymentForm->gateways = collect($paymentGateways->sortedForAdmin())
            ->map(fn (array $gateway): array => [
                'enabled' => $gateway['enabled'],
                'fee_percent' => $gateway['fee_percent'],
                'is_installment' => $gateway['is_installment'],
                'logo_path' => $gateway['logo_path'],
                'display_name' => $gateway['display_name'],
                'credentials' => $gateway['credentials'],
                'logo' => null,
            ])
            ->all();
    }

    public function sendTestBale(BaleSettings $settings, GeneralSettings $general): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->baleForm->validate();

        $settings->bot_username = $this->baleForm->bot_username;
        $settings->bot_token = $this->baleForm->bot_token;
        $settings->chat_id = $this->baleForm->chat_id;
        $settings->save();

        $message = __('general.bale_test_message', [
            'site' => $general->title,
            'bot' => $settings->bot_username,
        ]);

        $result = dispatch_sync(new SendBaleMessageJob(
            $settings->chat_id,
            $message,
            $settings->bot_token,
        ));

        if ($result['ok'] ?? false) {
            Flux::toast(variant: 'success', text: __('general.bale_test_sent'));

            return;
        }

        $error = $result['error'] ?? __('general.bale_test_failed');

        Log::error('Bale test message failed from settings panel.', [
            'chat_id' => $settings->chat_id,
            'bot_username' => $settings->bot_username,
            'error' => $error,
        ]);

        Flux::toast(
            variant: 'danger',
            text: __('general.bale_test_failed_with_reason', ['reason' => $error]),
        );
    }

    public function generateSecret(): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->maintenanceForm->secret = Str::random(32);
    }

    public function enableMaintenance(MaintenanceSettings $settings): void
    {
        $this->authorize('administrator_setting_option_update');

        $this->maintenanceForm->validate();

        $settings->message = $this->maintenanceForm->message;
        $settings->secret = $this->maintenanceForm->secret;
        $settings->retry = $this->maintenanceForm->retry;
        $settings->refresh = $this->maintenanceForm->refresh;
        $settings->save();

        Artisan::call('down', array_filter([
            '--render' => 'errors.503',
            '--secret' => $settings->secret,
            '--retry' => $settings->retry,
            '--refresh' => $settings->refresh,
            '--status' => 503,
        ], fn ($value) => $value !== null && $value !== ''));

        unset($this->isDown, $this->bypassUrl);

        Flux::toast(__('general.maintenance_enabled'));
    }

    public function disableMaintenance(): void
    {
        $this->authorize('administrator_setting_option_update');

        Artisan::call('up');

        unset($this->isDown, $this->bypassUrl);

        Flux::toast(__('general.maintenance_disabled'));
    }

    protected function storeUpload($file, string $prefix, ?string $previous): string
    {
        $name = $prefix.'-'.Str::random(8).'.'.$file->getClientOriginalExtension();
        $path = $file->storeAs('settings', $name, 'public');

        if ($previous && $previous !== $path) {
            Storage::disk('public')->delete($previous);
        }

        return $path;
    }

    #[Layout('layouts.panels.administrator')]
    public function render()
    {
        return view('livewire.panel.administrator.setting-management.option.index');
    }
}
