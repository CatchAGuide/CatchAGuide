<?php

namespace App\Services\Guide\Area;

use App\Enums\GuideType;
use App\Models\GuideTag;
use App\Models\User;
use App\Models\UserInformation;
use Illuminate\Support\Facades\DB;

/**
 * Loads and saves the Guide Area profile form (Guide\Profile Livewire page).
 * Writes the same columns the old /profile/guide-profile page uses, so both stay consistent
 * during the beta. Payment methods for guests are saved by BookingTermsFormService (Trello #1024).
 */
class GuideProfileFormService
{
    public function __construct(
        private readonly GuideLanguageCatalog $languages,
        private readonly GuideTagService $tags,
    ) {}

    public function isCompany(User $user): bool
    {
        return $user->guide_type === GuideType::COMPANY;
    }

    /** @return array<string, mixed> */
    public function state(User $user): array
    {
        $info = $user->information;
        $tags = $this->tags->valuesFor($user);

        return [
            'displayName' => (string) ($info?->display_name ?: $this->defaultDisplayName($user)),
            'languages' => $this->languages->parse($info?->languages),
            'aboutMe' => (string) ($info?->about_me ?? ''),
            'favoriteFish' => (string) ($info?->favorite_fish ?? ''),
            'fishingSince' => $info?->fishing_start_year ? (string) $info->fishing_start_year : '',
            'crewSize' => $info?->crew_size ? (string) $info->crew_size : '',
            'foundedYear' => $info?->founded_year ? (string) $info->founded_year : '',
            'specialties' => $tags[GuideTag::KIND_SPECIALTY],
            'goodFor' => $tags[GuideTag::KIND_GOOD_FOR],
        ];
    }

    /**
     * The longest About me allowed: the configured limit, or the guide's existing text length
     * so a profile written under the old 5,000-character limit can still be saved.
     */
    public function aboutMeMax(User $user): int
    {
        $limit = (int) config('guide_area.profile.about_me_max', 1000);

        return max($limit, mb_strlen((string) $user->information?->about_me));
    }

    /** @param  array<string, mixed>  $data  validated form data */
    public function save(User $user, array $data): void
    {
        DB::transaction(function () use ($user, $data) {
            $info = $user->information ?? new UserInformation;

            $info->fill([
                'display_name' => trim((string) $data['displayName']),
                'languages' => $this->languages->format((array) $data['languages']),
                'about_me' => trim((string) $data['aboutMe']),
                'favorite_fish' => trim((string) $data['favoriteFish']),
                'fishing_start_year' => (int) $data['fishingSince'],
            ]);

            if ($this->isCompany($user)) {
                $info->fill([
                    'crew_size' => filled($data['crewSize'] ?? null) ? (int) $data['crewSize'] : null,
                    'founded_year' => filled($data['foundedYear'] ?? null) ? (int) $data['foundedYear'] : null,
                ]);
            }

            $info->save();
            if (! $user->information) {
                $user->information()->associate($info);
                $user->save();
            }

            $this->tags->sync($user, GuideTag::KIND_SPECIALTY, (array) ($data['specialties'] ?? []));
            $this->tags->sync($user, GuideTag::KIND_GOOD_FOR, (array) ($data['goodFor'] ?? []));
        });
    }

    private function defaultDisplayName(User $user): string
    {
        if ($this->isCompany($user) && filled($user->information?->company_name)) {
            return (string) $user->information->company_name;
        }

        return (string) $user->firstname;
    }
}
