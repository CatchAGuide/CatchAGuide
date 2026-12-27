@if(session('crm_notice'))
    <div class="alert alert-success" role="status">{{ session('crm_notice') }}</div>
@endif
@if(session('crm_error'))
    <div class="alert alert-danger" role="alert">{{ session('crm_error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
