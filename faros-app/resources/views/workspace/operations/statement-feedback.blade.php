@if(session('status'))
    <p class="control-feedback" role="status">{{ session('status') }}</p>
@endif
@if(session('control_error'))
    <p class="control-feedback error" role="alert">{{ session('control_error') }}</p>
@endif
@if($errors->any())
    <div class="control-feedback error" role="alert">
        <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
    </div>
@endif
