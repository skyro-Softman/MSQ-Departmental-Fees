@extends('layouts.app')
@section('title', 'Admin accounts · Departmental Fee Payment Portal')
@section('main_class', 'wide')
@section('content')
<h1>Admin accounts</h1>
<p><a class="btn" href="{{ route('admin.accounts.create') }}">Add a body admin</a></p>

<div class="table-wrap">
<table>
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach ($accounts as $a)
        <tr>
            <td>{{ $a->name }}</td>
            <td>{{ $a->email }}</td>
            <td>{{ $a->isSuper() ? 'Super admin' : $a->body?->code.' admin' }}</td>
            <td>{{ $a->is_active ? 'Active' : 'Deactivated' }}</td>
            <td>
                @if ($a->id !== auth('admin')->id())
                    <form method="post" action="{{ route('admin.accounts.toggle', $a) }}">
                        @csrf
                        <button class="link">{{ $a->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                    </form>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@endsection
