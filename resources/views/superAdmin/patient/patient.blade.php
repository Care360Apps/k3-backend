@extends('layout.mainlayout_admin',['activePage' => 'patients'])

@section('title',__('All patient'))

@section('content')

<section class="section">
    @include('layout.breadcrumb',[
    'title' => __('Patient'),
    ])
    <div class="section_body">
        @if (session('status'))
        @include('superAdmin.auth.status',[
        'status' => session('status')])
        @endif
        <div class="card">
            <div class="card-header w-100 text-right d-flex justify-content-between">
                @include('superAdmin.auth.exportButtons')
                <div class="d-flex justify-content-end">
                    @role('super admin')
                        <form method="POST" action="{{ url('logout_all_patients') }}" class="d-inline" style="display:inline-block;margin:0">
@csrf
<button type="submit" class="px-4" onclick="return confirm('{{ __('Are you sure you want to logout all patients?') }}')" style="background:none;border:0;cursor:pointer;padding:0">{{ __('Logout All') }}</button>
</form>
                    @endrole
                    @can('patient_add')
                        <a href="{{ url('patient/create') }}">{{__("Add New") }}</a>
                    @endcan
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="datatable table table-hover table-center mb-0 text-center">
                        <thead>
                            <tr>
                                <th>
                                    <input name="select_all" value="1" id="master" type="checkbox" />
                                    <label for="master"></label>
                                </th>
                                <th>#</th>
                                <th>{{__('User Name')}}</th>
                                <th>{{__('email')}}</th>
                                <th>{{__('Status')}}</th>
                                @if (Gate::check('patient_edit') || Gate::check('patient_delete'))
                                <th>{{__('Actions')}}</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                            <tr>
                                <td>
                                    <input type="checkbox" name="id[]" value="{{$user->id}}" id="{{$user->id}}"
                                        data-id="{{ $user->id }}" class="sub_chk">
                                    <label for="{{$user->id}}"></label>
                                </td>
                                <td>{{ $loop->iteration }}</td>
                                <td>
                                    <p class="table-avatar">
                                        <a href="{{ url('patient/'.$user->id) }}" class="avatar avatar-sm mr-2">
                                            <img class="avatar-img rounded-circle" src="{{ $user->fullImage }}"
                                                alt="patient Image"></a>
                                        <a href="{{ url('patient/'.$user->id) }}">{{ $user->name }}</a>
                                    </p>
                                </td>
                                <td>
                                    <span class="text_transform_none">{{ $user->email }}</span>
                                </td>
                                <td>
                                    <label class="cursor-pointer">
                                        <input type="checkbox" id="status{{$user->id}}" class="custom-switch-input"
                                            name="status" onchange="change_status('user',{{ $user->id }})" {{
                                            $user->status == 1 ? 'checked' : '' }}>
                                        <span class="custom-switch-indicator"></span>
                                    </label>
                                </td>
                                @if (Gate::check('patient_edit') || Gate::check('patient_delete'))
                                    <td>
                                        <a href="{{ url('patient/'.$user->id) }}" class="text-info">
                                            <i class="far fa-eye"></i>
                                        </a>
                                        @can('patient_edit')
                                        <a class="text-success" href="{{url('patient/'.$user->id.'/edit/')}}">
                                            <i class="far fa-edit"></i>
                                        </a>
                                        @endcan
                                        @can('patient_delete')
                                        <a class="text-danger" href="javascript:void(0);"
                                            onclick="deleteData('patient',{{ $user->id }})">
                                            <i class="far fa-trash-alt"></i>
                                        </a>
                                        <form method="POST" action="{{route('loginAsPatient', $user->id)}}" class="d-inline" style="display:inline-block;margin:0">
@csrf
<button type="submit" data-toggle="tooltip" data-placement="top" title="{{__('Login as')}}" onclick="return confirm('{{ __('Switch to this account?') }}')" style="background:none;border:0;cursor:pointer;padding:0">
                                            <i class="fas fa-sign-in-alt"></i>
                                        </button>
</form>
                                        <form method="POST" action="{{route('logoutUser', $user->id)}}" class="d-inline" style="display:inline-block;margin:0">
@csrf
<button type="submit" data-toggle="tooltip" data-placement="top" title="{{__('Logout')}}" onclick="return confirm('{{__('Are you sure you want to logout this user?')}}')" style="background:none;border:0;cursor:pointer;padding:0">
                                            <i class="fas fa-sign-out-alt text-danger"></i>
                                        </button>
</form>
                                        @endcan
                                        @if (auth()->user()->hasRole('doctor'))
                                        <a href="{{ url('create_appointment/'.$user->id) }}" data-toggle="tooltip"
                                            data-placement="top" title="{{ __('Add Appointment') }}">
                                            <i class="far fa-solid fa-calendar-check"></i>
                                        </a>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer">
                <input type="button" value="delete selected" onclick="deleteAll('patient_all_delete')"
                    class="btn btn-primary">
            </div>
        </div>
    </div>
</section>

@endsection
