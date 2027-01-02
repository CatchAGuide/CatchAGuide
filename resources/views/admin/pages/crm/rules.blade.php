@extends('admin.layouts.app')

{{-- Backoffice › Sales › Rules & logic, laid out like the CRM mockup (EnRules). Not connected to the case flow yet. --}}

@section('title', __('crm.rules.heading'))

@section('content')
<div class="bo-page">
    @include('admin.pages.crm.partials.notices')
    @livewire('admin.crm.rules-editor')
</div>
@endsection
