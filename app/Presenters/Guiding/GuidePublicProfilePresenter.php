<?php

namespace App\Presenters\Guiding;

use App\Enums\CertificateStatus;
use App\Enums\GuideType;
use App\Models\GuideCertificate;
use App\Models\GuideTag;
use App\Models\User;
use App\Models\UserInformation;
use App\Services\Guide\Area\GuideLanguageCatalog;
use App\Support\CountryList;

/**
 * The guide block guests see on a tour page: the name the guide chose in the Guide Area,
 * fishing details, specialty / good-for tags, verified documents and the provider's
 * legal details when they have been filled in. Empty legal fields are omitted, and the
 * legal block itself is omitted when nothing is filled in.
 */
class GuidePublicProfilePresenter
{
    public function __construct(private GuideLanguageCatalog $languages) {}

    /**
     * @return array{
     *     name: string,
     *     about: ?string,
     *     fishing_since: ?int,
     *     favorite_fish: ?string,
     *     languages: array<int, string>,
     *     provider_type: ?string,
     *     specialties: array<int, string>,
     *     good_for: array<int, string>,
     *     verified_documents: array<int, string>,
     *     legal_rows: array<int, array{key: string, label: string, value: string}>
     * }
     */
    public function present(User $guide): array
    {
        $info = $guide->information;
        $tags = $guide->guideTags()->get(['id', 'user_id', 'kind', 'value', 'is_custom', 'position']);
        $provider = $this->providerLabels($guide->guide_type);

        $verified = $guide->guideCertificates()
            ->where('status', CertificateStatus::Verified->value)
            ->orderBy('type')
            ->get(['id', 'user_id', 'type', 'title', 'valid_until', 'status'])
            ->reject(fn (GuideCertificate $certificate) => $certificate->isExpired())
            ->map(fn (GuideCertificate $certificate) => $certificate->label())
            ->unique()
            ->values()
            ->all();

        return [
            'name' => $this->name($guide),
            'about' => $this->filled($info?->about_me),
            'fishing_since' => $this->year($info?->fishing_start_year),
            'favorite_fish' => $this->filled($info?->favorite_fish),
            'languages' => $this->languageLabels($info?->languages),
            'provider_type' => $provider['short'],
            'specialties' => $this->labels($tags, GuideTag::KIND_SPECIALTY),
            'good_for' => $this->labels($tags, GuideTag::KIND_GOOD_FOR),
            'verified_documents' => $verified,
            'legal_rows' => $this->legalRows($info, $provider['legal']),
        ];
    }

    public function name(User $guide): string
    {
        $displayName = trim((string) ($guide->information?->display_name ?? ''));

        return $displayName !== '' ? $displayName : (string) $guide->firstname;
    }

    /**
     * @param  iterable<GuideTag>  $tags
     * @return array<int, string>
     */
    private function labels(iterable $tags, string $kind): array
    {
        return collect($tags)
            ->where('kind', $kind)
            ->map(fn (GuideTag $tag) => $tag->label())
            ->values()
            ->all();
    }

    /**
     * @return array{short: ?string, legal: ?string}
     */
    private function providerLabels(mixed $type): array
    {
        if ($type === GuideType::COMPANY) {
            return [
                'short' => __('guidings.guide_provider_company'),
                'legal' => __('guidings.guide_provider_company_trader'),
            ];
        }

        if ($type === GuideType::PRIVATE) {
            return [
                'short' => __('guidings.guide_provider_private'),
                'legal' => __('guidings.guide_provider_private'),
            ];
        }

        return ['short' => null, 'legal' => null];
    }

    /**
     * @return array<int, string>
     */
    private function languageLabels(mixed $stored): array
    {
        return array_map(
            fn (string $value) => $this->languages->label($value),
            $this->languages->parse(is_string($stored) ? $stored : null),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, value: string}>
     */
    private function legalRows(?UserInformation $info, ?string $providerType): array
    {
        $rows = [];

        if ($providerType !== null && $providerType !== '') {
            $rows[] = [
                'key' => 'provider_type',
                'label' => __('guidings.guide_provider_type'),
                'value' => $providerType,
            ];
        }

        $company = $this->filled($info?->company_name);
        if ($company !== null) {
            $rows[] = [
                'key' => 'company',
                'label' => __('guidings.guide_legal_company'),
                'value' => $company,
            ];
        }

        $address = $info ? $this->address($info) : null;
        if ($address !== null) {
            $rows[] = [
                'key' => 'address',
                'label' => __('guidings.guide_legal_address'),
                'value' => $address,
            ];
        }

        return $rows;
    }

    private function address(UserInformation $info): ?string
    {
        return $this->formatAddress($info->address, $info->address_number, $info->postal, $info->city, $info->country)
            ?? $this->formatAddress($info->billing_address, $info->billing_address_number, $info->billing_postal, $info->billing_city, $info->billing_country);
    }

    private function formatAddress(mixed $street, mixed $number, mixed $postal, mixed $city, mixed $country): ?string
    {
        $line1 = trim($this->text($street).' '.$this->text($number));
        $line2 = trim($this->text($postal).' '.$this->text($city));
        $line3 = $this->countryName($country);
        $parts = array_values(array_filter(
            [$line1, $line2, $line3],
            fn (?string $part) => $part !== null && $part !== '',
        ));

        return $parts === [] ? null : implode(', ', $parts);
    }

    private function countryName(mixed $stored): ?string
    {
        $stored = trim((string) ($stored ?? ''));
        if ($stored === '') {
            return null;
        }

        $code = CountryList::normalize($stored);

        return $code === null ? $stored : (CountryList::name($code) ?? $stored);
    }

    private function filled(mixed $value): ?string
    {
        $value = $this->text($value);

        return $value === '' ? null : $value;
    }

    private function text(mixed $value): string
    {
        return trim((string) ($value ?? ''));
    }

    private function year(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $year = (int) $value;
        $current = (int) date('Y');

        if ($year < 1900 || $year > $current) {
            return null;
        }

        return $year;
    }
}
