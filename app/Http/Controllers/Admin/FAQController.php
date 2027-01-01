<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFaqRequest;
use App\Http\Requests\Admin\UpdateFaqRequest;
use App\Models\Faq;
use Illuminate\Http\Request;

class FAQController extends Controller
{

    public function home(){
        $frequentlyAskedQuestions = Faq::where('page','=','home')->get();
      
        return view('admin.pages.faq.index', [
            'frequentlyAskedQuestions' => $frequentlyAskedQuestions,
            'page' => 'home'
        ]);
    }

    public function vacations()
    {
        $frequentlyAskedQuestions = Faq::where('page', '=', 'vacations')->get();

        return view('admin.pages.faq.index', [
            'frequentlyAskedQuestions' => $frequentlyAskedQuestions,
            'page' => 'vacations',
        ]);
    }

    public function offers()
    {
        $frequentlyAskedQuestions = Faq::where('page', '=', 'offers')->get();

        return view('admin.pages.faq.index', [
            'frequentlyAskedQuestions' => $frequentlyAskedQuestions,
            'page' => 'offers',
        ]);
    }

    public function vacationTrips()
    {
        $frequentlyAskedQuestions = Faq::where('page', '=', 'vacation-trips')->get();

        return view('admin.pages.faq.index', [
            'frequentlyAskedQuestions' => $frequentlyAskedQuestions,
            'page' => 'vacation-trips',
        ]);
    }

    public function vacationCamps()
    {
        $frequentlyAskedQuestions = Faq::where('page', '=', 'vacation-camps')->get();

        return view('admin.pages.faq.index', [
            'frequentlyAskedQuestions' => $frequentlyAskedQuestions,
            'page' => 'vacation-camps',
        ]);
    }

    public function giftVoucher()
    {
        $frequentlyAskedQuestions = Faq::where('page', '=', 'gift-voucher')->get();

        return view('admin.pages.faq.index', [
            'frequentlyAskedQuestions' => $frequentlyAskedQuestions,
            'page' => 'gift-voucher',
        ]);
    }

    // public function index()
    // {
    //     return view('admin.pages.faq.index', [
    //         'faqs' => Faq::all()
    //     ]);
    // }

    public function create($page)
    {
        return view('admin.pages.faq.create',compact('page'));
    }

    public function store(StoreFaqRequest $request)
    {
        $data = $request->validated();
        
        Faq::create($data);

        if($data['page'] == 'home'){
            return redirect()->route('admin.faq.home')->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'vacations') {
            return redirect()->route('admin.faq.vacations')->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'vacation-trips') {
            return redirect()->route('admin.faq.vacation-trips')->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'vacation-camps') {
            return redirect()->route('admin.faq.vacation-camps')->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'offers') {
            return redirect()->route('admin.faq.offers')->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'gift-voucher') {
            return redirect()->route('admin.faq.gift-voucher')->with('success', __('admin.flash.created', ['item' => __('admin.flash.items.faq')]));
        }
    }

    public function show(Faq $faq)
    {
        //
    }

    public function edit(Faq $faq,$page)
    {

        return view('admin.pages.faq.edit', [
            'faq' => $faq,
            'page' => $page
        ]);
    }

    public function update(UpdateFaqRequest $request, Faq $faq)
    {
        $data = $request->validated();

        $faq->update($data);

        if($data['page'] == 'home'){
            return redirect()->route('admin.faq.home')->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'vacations') {
            return redirect()->route('admin.faq.vacations')->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'vacation-trips') {
            return redirect()->route('admin.faq.vacation-trips')->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'vacation-camps') {
            return redirect()->route('admin.faq.vacation-camps')->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'offers') {
            return redirect()->route('admin.faq.offers')->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.faq')]));
        }

        if ($data['page'] === 'gift-voucher') {
            return redirect()->route('admin.faq.gift-voucher')->with('success', __('admin.flash.updated', ['item' => __('admin.flash.items.faq')]));
        }
    }

    public function destroy(Faq $faq)
    {
        
        $faq->delete();

        return back()->with('success', __('admin.flash.deleted', ['item' => __('admin.flash.items.faq')]));
    }
}
