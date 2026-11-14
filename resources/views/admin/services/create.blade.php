@extends('admin.layouts.master', ['is_active_parent' => 'home', 'is_active' => 'services'])
@section('title', isset($service) ? 'Edit service' : __('admin.global.add_new_service'))

@section('content')
    <form id="kt_form" class="form row d-flex flex-column flex-lg-row addForm" data-kt-redirect="{{ route('admin.services.index') }}"
          action="{{ isset($service) ? route('admin.services.update', $service->id) : route('admin.services.store') }}" method="POST">
        @csrf
        @isset($service)
            @method('PATCH')
        @endisset

        <div class="page-content-header mb-5">
            <h2 class="table-title">{{ isset($service) ? 'Edit service' : __('admin.global.add_new_service') }}</h2>
        </div>

        <!-- Sidebar: Status Section -->
        <div class="d-flex flex-column gap-5 col-lg-3 mb-7">
            <div class="card card-flush">
                <div class="card-header">
                    <div class="card-title">
                        <h3>Is Packages</h3>
                    </div>
                    <div class="card-toolbar">
                        <label class="form-check form-switch form-check-custom form-check-solid">
                            <input type="hidden" name="is_featured" value="0">
                            <input class="form-check-input btn active_operation" type="checkbox" name="is_featured"
                                   @if(isset($service) && $service->is_featured == 1) checked @endif value="1">
                        </label>
                    </div>
                </div>
            </div>
            {{-- <div class="card card-flush">
                <div class="card-header justify-content-center p-5">
                    <div class="card-toolbar">
                        <div class="image-input image-input-outline" data-kt-image-input="true">
                            <div class="image-input-wrapper w-200px h-200px" style="background-image: url({{ isset($service) && $service->image ? asset($service->image) : asset('admin_assets/media/svg/files/blank-image.svg') }})"></div>
                            <label class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-body shadow" data-kt-image-input-action="change" data-bs-toggle="tooltip" title="Change image">
                                <i class="bi bi-pencil-fill fs-7"></i>
                                <input type="file" name="image" accept=".png, .jpg, .jpeg" />
                            </label>
                            <span class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-body shadow" data-kt-image-input-action="cancel" data-bs-toggle="tooltip" title="Cancel image">
                                <i class="bi bi-x fs-2"></i>
                            </span>
                        </div>

                    </div>

                </div>

            </div>
            <div class="card card-flush">
                <div class="card-header justify-content-center p-5">
                    <label class="available">Icon Image</label>
                    <div class="card-toolbar">
                        <div class="image-input image-input-outline" data-kt-image-input="true">
                            <div class="image-input-wrapper w-200px h-200px" style="background-image: url({{ isset($service) && $service->icon ? asset($service->icon) : asset('admin_assets/media/svg/files/blank-image.svg') }})"></div>
                            <label class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-body shadow" data-kt-image-input-action="change" data-bs-toggle="tooltip" title="Change image">
                                <i class="bi bi-pencil-fill fs-7"></i>
                                <input type="file" name="icon" accept=".png, .jpg, .jpeg" />
                            </label>
                            <span class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-body shadow" data-kt-image-input-action="cancel" data-bs-toggle="tooltip" title="Cancel image">
                                <i class="bi bi-x fs-2"></i>
                            </span>
                        </div>

                    </div>

                </div>

            </div> --}}
        </div>

        <!-- Main Content: Service Details -->
        <div class="d-flex flex-column flex-row-fluid gap-3 col-lg-9">
            <div class="card card-flush generalDataTap">
                <div class="card-header">
                    <h3 class="card-title">Name And Price</h3>
                </div>
                <div class="card-body pt-0">

                    <div class="mb-5">
                        <label class="required form-label">{{ __('admin.form.title') }}</label>
                        <input type="text" name="name" class="form-control" placeholder="Enter Service Title"
                               value="{{ isset($service) ? $service->name : ''}}">
                    </div>
                    <div class="mb-5">
                        <label class="form-label">Price ($)</label>
                        <input type="number" name="price" step="0.01" min="0" class="form-control"
                               placeholder="e.g. 150.00 — leave empty if not sold in POS"
                               value="{{ isset($service) && $service->price !== null ? $service->price : '' }}">
                        <div class="text-muted fs-8 mt-1">Used by the POS. Leave empty to make the service non-sellable there.</div>
                    </div>
                    <div class="mb-5">
                        <label class="form-label">Duration (minutes)</label>
                        <input type="number" name="duration_minutes" step="5" min="5" max="480" class="form-control"
                               placeholder="20"
                               value="{{ isset($service) ? $service->duration_minutes : 20 }}">
                        <div class="text-muted fs-8 mt-1">
                            Shown on the website's price list ("30 min"). It does not change how long a booking
                            holds a chair — that is the appointment length in Booking &amp; Hours.
                        </div>
                    </div>
                    <div class="mb-5">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="4" placeholder="Service description">{{ isset($service) ? $service->description : '' }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <!-- Submit Buttons -->
        <div class="page-buttuns mt-5">
            <div class="row justify-content-between">
                <div class="d-flex justify-content-end">
                    <button type="submit" id="kt_submit" class="btn btn-primary">
                        <span class="indicator-label">{{ __('admin.admins.save') }}</span>
                        <span class="indicator-progress">{{ __('admin.admins.please_wait') }}
                            <span class="spinner-border spinner-border-sm align-middle ms-2"></span>
                        </span>
                    </button>
                    <a href="{{ route('admin.services.index') }}" class="btn btn-light me-5 cancel">{{ __('admin.form.cancel') }}</a>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script src="{{ asset('admin_assets/js/dashboard/handleSubmitForm.js') }}"></script>
@endpush
