@use('App\Support\Backoffice\AdminShell')
{{-- Every admin page extends this. The old /admin renders admin.layouts.legacy, /backoffice its own shell. --}}
@extends(AdminShell::layout())
