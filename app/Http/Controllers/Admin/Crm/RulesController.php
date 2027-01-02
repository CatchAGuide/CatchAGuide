<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Backoffice › Sales › Rules & logic. The editor is the Livewire component Admin\Crm\RulesEditor;
 * what it saves is not read by the CRM workflow yet.
 */
class RulesController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.pages.crm.rules');
    }
}
