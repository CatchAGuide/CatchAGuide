<?php

namespace App\Http\Controllers\Admin\Crm;

use App\Http\Controllers\Controller;
use App\Services\Crm\TodayQuery;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin › Sales › To do today.
 */
class TodayController extends Controller
{
    public function __invoke(Request $request, TodayQuery $query): View
    {
        $filter = in_array($request->query('filter'), TodayQuery::FILTERS, true) ? $request->query('filter') : 'all';
        $mine = $request->boolean('mine');
        $result = $query->get($request->user('employees'), $filter, $mine);

        return view('admin.pages.crm.today', [
            'rows' => $result['rows'],
            'counts' => $result['counts'],
            'filter' => $filter,
            'mine' => $mine,
            'filters' => TodayQuery::FILTERS,
        ]);
    }
}
