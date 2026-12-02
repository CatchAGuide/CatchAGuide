{{-- File picker for a support message (wire:model="files", up to guide_area.support.max_files). $inputId --}}
@php
    $maxFiles = (int) config('guide_area.support.max_files', 3);
    $maxMb = (int) round(config('guide_area.support.max_kb', 10240) / 1024);
@endphp
<div class="ga-field">
    <span class="ga-label">{{ __('guide_area.support.fields.files') }} <span class="ga-optional">{{ __('guide_area.common.optional') }}</span></span>

    @if (count($files) > 0)
        <ul class="ga-support__files">
            @foreach ($files as $i => $file)
                <li wire:key="file-{{ $inputId }}-{{ $i }}">
                    <i class="fas fa-paperclip" aria-hidden="true"></i>
                    <span class="ga-support__file-name">{{ $file->getClientOriginalName() }}</span>
                    <button type="button" wire:click="removeFile({{ $i }})" aria-label="{{ __('guide_area.support.remove_file', ['name' => $file->getClientOriginalName()]) }}">
                        <i class="fas fa-times" aria-hidden="true"></i>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @if (count($files) < $maxFiles)
        <label class="ga-btn ga-btn--outline ga-btn--sm ga-support__attach" for="{{ $inputId }}">
            <i class="fas fa-paperclip" aria-hidden="true"></i> {{ __('guide_area.support.add_files') }}
        </label>
        <input id="{{ $inputId }}" type="file" class="ga-visually-hidden" wire:model="files" multiple
               accept="{{ collect(config('guide_area.support.mimes'))->map(fn ($m) => '.'.$m)->join(',') }}">
    @endif
    <span wire:loading wire:target="files" class="ga-help">{{ __('guide_area.support.uploading') }}</span>
    <p class="ga-help">{{ __('guide_area.support.files_help', ['count' => $maxFiles, 'mb' => $maxMb]) }}</p>
    @error('files') <p class="ga-error">{{ $message }}</p> @enderror
    @error('files.*') <p class="ga-error">{{ $message }}</p> @enderror
</div>
