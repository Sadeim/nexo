@extends('admin.layouts.master', ['is_active_parent' => 'settings', 'is_active' => 'settings'])
@section('title')
    {{ __('admin.form.settings') }}
@endsection
@section('content')
    <div class="d-flex flex-column flex-column-fluid" id="kt_content">
        <div class="d-flex flex-column-fluid">
            <div class="container">
                <div class="row">
                    <div class="col-12">
                        <div class="card card-custom card-stretch gutter-b">
                            <div class="card card-custom">
                                <div class="card">
                                    <div class="card-header">
                                        <div class="card-title fs-3 fw-bold">Website Settings</div>
                                    </div>
                                    <form id="kt_form" class="form fv-plugins-bootstrap5 fv-plugins-framework"
                                        action="{{ route('admin.settings.update') }}" method="POST"
                                        data-kt-redirect="{{ route('admin.settings.index') }}" enctype='multipart/form-data'
                                        novalidate="novalidate">
                                        @csrf
                                        <div class="card-body p-9">
                                            <div class="row mb-5">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Browser Icon</div>
                                                </div>

                                                <div class="col-lg-8">
                                                    <div class="image-input image-input-outline" data-kt-image-input="true"
                                                        style="background-image: url('assets/media/svg/files/blank-image.svg')">
                                                        <div class="image-input-wrapper w-125px h-125px bgi-position-center"
                                                            style="background-size: 75%; background-image: url({{ $settings->valueOf('browser_icon') !== null ? $settings->valueOf('browser_icon') : asset('admin_assets/media/svg/brand-logos/volicity-9.svg') }})">
                                                        </div>
                                                        <label
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="change" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-pencil-fill fs-7"></i>
                                                            <input type="file" name="browser_icon"
                                                                accept=".png, .jpg, .jpeg">
                                                        </label>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="cancel" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="remove" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                    </div>
                                                    <div class="form-text">Allowed formats: png, jpg, jpeg.</div>
                                                </div>
                                            </div>

                                            <div class="row mb-5">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Website Logo</div>
                                                </div>

                                                <div class="col-lg-8">
                                                    <div class="image-input image-input-outline" data-kt-image-input="true"
                                                        style="background-image: url('assets/media/svg/files/blank-image.svg')">
                                                        <div class="image-input-wrapper w-125px h-125px bgi-position-center"
                                                            style="background-size: 75%; background-image: url({{ $settings->valueOf('company_logo') !== null ? $settings->valueOf('company_logo') : asset('admin_assets/media/svg/brand-logos/volicity-9.svg') }})">
                                                        </div>
                                                        <label
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="change" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-pencil-fill fs-7"></i>
                                                            <input type="file" name="company_logo"
                                                                accept=".png, .jpg, .jpeg">
                                                        </label>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="cancel" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="remove" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                    </div>
                                                    <div class="form-text">Allowed formats: png, jpg, jpeg.</div>
                                                </div>
                                            </div>
                                            <div class="row mb-5">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Footer Logo</div>
                                                </div>
                                                <div class="col-lg-8">
                                                    <div class="image-input image-input-outline" data-kt-image-input="true"
                                                        style="background-image: url('assets/media/svg/files/blank-image.svg')">
                                                        <div class="image-input-wrapper w-125px h-125px bgi-position-center"
                                                            style="background-size: 75%; background-image: url({{ $settings->valueOf('company_logo_footer') !== null ? $settings->valueOf('company_logo_footer') : asset('admin_assets/media/svg/brand-logos/volicity-9.svg') }})">
                                                        </div>
                                                        <label
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="change" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-pencil-fill fs-7"></i>
                                                            <input type="file" name="company_logo_footer"
                                                                accept=".png, .jpg, .jpeg">
                                                        </label>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="cancel" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="remove" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                    </div>
                                                    <div class="form-text">Allowed formats: png, jpg, jpeg.</div>
                                                </div>
                                            </div>

                                            <div class="row mb-5">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Green Background</div>
                                                </div>
                                                <div class="col-lg-8">
                                                    <div class="image-input image-input-outline"
                                                        data-kt-image-input="true"
                                                        style="background-image: url('assets/media/svg/files/blank-image.svg')">
                                                        <div class="image-input-wrapper w-125px h-125px bgi-position-center"
                                                            style="background-size: 75%; background-image: url({{ $settings->valueOf('green_background') !== null ? $settings->valueOf('green_background') : asset('admin_assets/media/svg/brand-logos/volicity-9.svg') }})">
                                                        </div>
                                                        <label
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="change" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-pencil-fill fs-7"></i>
                                                            <input type="file" name="green_background"
                                                                accept=".png, .jpg, .jpeg">
                                                        </label>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="cancel" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="remove" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                    </div>
                                                    <div class="form-text">Allowed formats: png, jpg, jpeg.</div>
                                                </div>
                                            </div>
                                            <div class="row mb-5">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Beige Background</div>
                                                </div>
                                                <div class="col-lg-8">
                                                    <div class="image-input image-input-outline"
                                                        data-kt-image-input="true"
                                                        style="background-image: url('assets/media/svg/files/blank-image.svg')">
                                                        <div class="image-input-wrapper w-125px h-125px bgi-position-center"
                                                            style="background-size: 75%; background-image: url({{ $settings->valueOf('Beige_background') !== null ? $settings->valueOf('Beige_background') : asset('admin_assets/media/svg/brand-logos/volicity-9.svg') }})">
                                                        </div>
                                                        <label
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="change" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-pencil-fill fs-7"></i>
                                                            <input type="file" name="Beige_background"
                                                                accept=".png, .jpg, .jpeg">
                                                        </label>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="cancel" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                        <span
                                                            class="btn btn-icon btn-circle btn-active-color-primary w-25px h-25px bg-white shadow"
                                                            data-kt-image-input-action="remove" data-bs-toggle="tooltip"
                                                            data-kt-initialized="1">
                                                            <i class="bi bi-x fs-2"></i>
                                                        </span>
                                                    </div>
                                                    <div class="form-text">Allowed formats: png, jpg, jpeg.</div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Site Title</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="site_title"
                                                        value="{{ $settings->valueOf('site_title') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Email</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="email"
                                                        value="{{ $settings->valueOf('email') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Phone</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="phone"
                                                        value="{{ $settings->valueOf('phone') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">WhatsApp Number</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="whatsapp"
                                                        value="{{ $settings->valueOf('whatsapp') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            {{-- <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">LinkedIn</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="linkedin"
                                                        value="{{ $settings->valueOf('linkedin') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div> --}}
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Facebook</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="facebook"
                                                        value="{{ $settings->valueOf('facebook') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Instagram</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="instagram"
                                                        value="{{ $settings->valueOf('instagram') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Twitter</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="twitter"
                                                        value="{{ $settings->valueOf('twitter') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Geographical Location</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="address"
                                                        value="{{ $settings->valueOf('address') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            {{-- <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Geographical Location 2 </div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="address1"
                                                        value="{{ $settings->valueOf('address1') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div> --}}
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Website URL</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="web_address"
                                                        value="{{ $settings->valueOf('web_address') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Site description</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="site_description"
                                                        value="{{ $settings->valueOf('site_description') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Top Header Description</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control"
                                                        name="top_header_description"
                                                        value="{{ $settings->valueOf('top_header_description') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Working hours 1</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="hours_part1"
                                                        value="{{ $settings->valueOf('hours_part1') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Working hours 2</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="hours_part2"
                                                        value="{{ $settings->valueOf('hours_part2') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            {{-- The badge on the homepage: "5.0 · 243 Google reviews",
                                                 linked to the Google listing. Copied from Google by hand
                                                 when the numbers move — nothing fetches them. Leave
                                                 either empty and the badge is hidden. --}}
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Google rating</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="number" class="form-control" name="google_rating"
                                                        step="0.1" min="1" max="5" placeholder="5.0"
                                                        value="{{ $settings->valueOf('google_rating') }}">
                                                    <div class="text-muted fs-8 mt-1">The stars on Google, 1.0 – 5.0. Shown on the homepage with the count below.</div>
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Google review count</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="number" class="form-control" name="google_review_count"
                                                        step="1" min="0" placeholder="243"
                                                        value="{{ $settings->valueOf('google_review_count') }}">
                                                    <div class="text-muted fs-8 mt-1">How many reviews Google shows. Update it when it changes.</div>
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div>
                                            {{-- <div class="row mb-8">
                                                <div class="col-xl-3">
                                                    <div class="fs-6 fw-semibold mt-2 mb-3">Map Embed</div>
                                                </div>
                                                <div class="col-xl-9 fv-row fv-plugins-icon-container">
                                                    <input type="text" class="form-control" name="map_embed"
                                                        placeholder="paste the iframe embed code here"
                                                        value="{{ $settings->valueOf('map_embed') }}">
                                                    <div class="fv-plugins-message-container invalid-feedback"></div>
                                                </div>
                                            </div> --}}
                                        </div>
                                        <div class="card-footer d-flex justify-content-end py-6 px-9">
                                            <button type="reset"
                                                class="btn btn-light btn-active-light-primary me-2">Cancel</button>
                                            <button type="submit" class="btn btn-primary" id="kt_submit">Save</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('admin_assets/js/dashboard/handleSubmitForm.js') }}"></script>
@endpush
