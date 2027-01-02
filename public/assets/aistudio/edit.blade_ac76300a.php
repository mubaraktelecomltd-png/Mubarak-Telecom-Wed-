
@extends('admin.layouts.admin')

@section('title', 'Edit Login Notice')

@section('content')
<div class="container-fluid py-3">

    <div class="mb-4">
        <h4>Edit Login Notice</h4>
        <p class="text-muted">Update your existing notice.</p>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">

            <form action="{{ route('admin.login-notice.update', $notice->id) }}"
                  method="POST">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label class="form-label">Notice Title</label>

                    <input type="text"
                           name="title"
                           class="form-control"
                           value="{{ old('title', $notice->title) }}"
                           maxlength="150"
                           required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Notice Message</label>

                    <textarea name="body"
                              rows="6"
                              class="form-control"
                              required>{{ old('body', $notice->body) }}</textarea>
                </div>

                <div class="d-flex justify-content-between">
                    <a href="{{ route('admin.login-notice') }}"
                       class="btn btn-light">
                        Cancel
                    </a>

                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        Update Notice
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>
@endsection
