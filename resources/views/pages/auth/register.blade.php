<!DOCTYPE html>
<html lang="zxx">

<head>
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Links Of CSS File -->
    <link rel="stylesheet" href="{{ asset('assets/css/sidebar-menu.css') }} ">
    <link rel="stylesheet" href="{{ asset('assets/css/simplebar.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/prism.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/quill.snow.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/remixicon.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/swiper-bundle.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/jsvectormap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">

    @include('feeder::branding.head', [
        'portalName' => \Feeder\Core\Support\Branding\PortalBrand::RESELLER,
        'pageTitle' => 'Reseller Registration',
    ])

    <style>
        .register-shell {
            min-height: 100vh;
        }

        .register-card {
            min-height: auto;
            height: auto;
            padding-top: 52px !important;
        }

        .register-content {
            min-height: auto;
            height: auto;
        }

        .wizard-tabs2 .nav-link {
            flex: 1 1 220px;
            padding: 0;
        }

        .mobile-step-summary {
            display: none;
        }

        .wizard-step {
            position: relative;
            flex: 1;
            min-width: 0;
        }

        .wizard-step:not(:last-child)::after {
            content: "";
            position: absolute;
            top: 24px;
            left: calc(100% + 6px);
            width: calc(100% - 12px);
            height: 3px;
            background: rgba(239, 73, 35, 0.16);
            z-index: 0;
        }

        .wizard-step.active-step:not(:last-child)::after,
        .wizard-step.completed-step:not(:last-child)::after {
            background: #EF4923;
        }

        .wizard-step .nav-link {
            width: 100%;
            position: relative;
            z-index: 1;
        }

        .wizard-step .step-number {
            transition: all .2s ease;
            background: transparent !important;
            box-shadow: none !important;
            opacity: 1;
        }

        .wizard-step.active-step .step-number,
        .wizard-step.completed-step .step-number {
            color: #EF4923 !important;
        }

        .wizard-step.active-step h4,
        .wizard-step.completed-step h4 {
            color: #EF4923;
        }

        .form-control-icon {
            padding-left: 3rem;
        }

        .input-icon {
            position: absolute;
            top: 50%;
            left: 18px;
            transform: translateY(-50%);
            color: #A9A9C8;
            font-size: 20px;
            pointer-events: none;
        }

        .password-toggle-btn {
            position: absolute;
            top: 50%;
            right: 14px;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #A9A9C8;
            padding: 0;
        }

        .field-error {
            display: none;
            margin-top: 8px;
            color: #dc3545;
            font-size: 14px;
            font-weight: 500;
        }

        .field-error.is-visible {
            display: block;
        }

        .form-control.is-invalid {
            border-color: #dc3545;
            box-shadow: 0 0 0 .2rem rgba(220, 53, 69, 0.12);
        }

        .registration-combobox {
            position: relative;
        }

        .registration-combobox-list {
            position: absolute;
            z-index: 30;
            left: 0;
            right: 0;
            top: calc(100% + 0.35rem);
            margin: 0;
            padding: 0.35rem 0;
            list-style: none;
            background: #fff;
            border: 1px solid rgba(15, 23, 42, 0.12);
            border-radius: 8px;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.12);
            max-height: 240px;
            overflow: auto;
        }

        .registration-combobox-list[hidden] {
            display: none !important;
        }

        .registration-combobox-option {
            display: block;
            width: 100%;
            border: 0;
            background: transparent;
            text-align: left;
            padding: 0.65rem 0.9rem;
            cursor: pointer;
            font-size: 14px;
            color: #0f172a;
        }

        .registration-combobox-option:hover,
        .registration-combobox-option.is-active,
        .registration-combobox-option:focus {
            background: rgba(239, 73, 35, 0.08);
            color: #EF4923;
        }

        .registration-combobox-option:focus-visible,
        .password-toggle-btn:focus-visible,
        .auth-theme-toggle:focus-visible {
            outline: 2px solid #EF4923;
            outline-offset: 2px;
        }

        .registration-combobox-empty {
            padding: 0.75rem 0.9rem;
            font-size: 13px;
            color: #64748b;
        }

        .registration-combobox.is-disabled .form-control {
            background-color: #f3f4f6;
            cursor: not-allowed;
        }

        .step-one-alert {
            display: none;
        }

        .step-one-alert.is-visible {
            display: block;
        }

        .upload-square {
            position: relative;
            border: 1px dashed rgba(239, 73, 35, 0.25);
            border-radius: 18px;
            background: #fff7f4;
            min-height: 250px;
            padding: 18px;
            position: relative;
            aspect-ratio: 1 / 1;
            width: 100%;
            border-radius: 16px;
            border: 1px solid rgba(239, 73, 35, 0.14);
            overflow: hidden;
            background: linear-gradient(180deg, rgba(239, 73, 35, 0.05), rgba(239, 73, 35, 0.01));
        }

        .upload-overlay {
            position: absolute;
            inset: 0;
            z-index: 2;
            padding: 14px;
            display: flex;
            align-items: flex-start;
            justify-content: flex-end;
            pointer-events: none;
        }

        .upload-chip {
            position: relative;
            pointer-events: auto;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 14px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.94);
            border: 1px solid rgba(239, 73, 35, 0.2);
            box-shadow: 0 10px 24px rgba(30, 41, 59, 0.08);
            color: #EF4923;
            font-weight: 600;
        }

        .upload-chip input {
            position: absolute;
            inset: 0;
            opacity: 0;
            cursor: pointer;
        }

        .upload-square img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: none;
        }

        .upload-square.has-preview img {
            display: block;
        }

        .upload-box-guide {
            position: absolute;
            inset: 0;
            z-index: 3;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 18px 16px 52px;
            text-align: center;
            pointer-events: none;
        }

        .upload-empty-state {
            width: 100%;
            max-width: 280px;
        }

        .upload-box-guide .view-guidelines-link {
            pointer-events: auto;
        }

        .upload-square.has-preview .upload-empty-state {
            display: none;
        }

        .upload-square.has-preview .upload-box-guide {
            justify-content: flex-end;
            padding-bottom: 16px;
        }

        .upload-square.is-upload-locked .upload-chip {
            opacity: 0.55;
            pointer-events: none;
        }

        .upload-square.is-upload-locked .upload-chip input {
            cursor: not-allowed;
            pointer-events: none;
        }

        .upload-square.has-preview .upload-overlay {
            background: linear-gradient(180deg, rgba(17, 24, 39, 0.04), rgba(17, 24, 39, 0));
        }

        .upload-square.has-saved-photo .upload-empty-state {
            opacity: 0.35;
        }

        .upload-saved-label {
            display: none;
            position: absolute;
            bottom: 12px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(239, 73, 35, 0.12);
            color: #EF4923;
            font-size: 13px;
            font-weight: 600;
            padding: 4px 12px;
            border-radius: 999px;
            z-index: 2;
        }

        .upload-square.has-saved-photo .upload-saved-label {
            display: block;
        }

        .btn-primary {
            background-color: #EF4923;
            border-color: #EF4923;
        }

        .btn-primary:hover,
        .btn-primary:focus,
        .btn-primary:active {
            background-color: #d9411d !important;
            border-color: #d9411d !important;
            color: #fff !important;
            box-shadow: 0 0 0 .2rem rgba(239, 73, 35, 0.18) !important;
        }

        .btn-outline-secondary:hover,
        .btn-outline-secondary:focus,
        .btn-outline-secondary:active {
            background-color: rgba(239, 73, 35, 0.08) !important;
            border-color: #EF4923 !important;
            color: #EF4923 !important;
            box-shadow: 0 0 0 .2rem rgba(239, 73, 35, 0.14) !important;
        }

        .otp-step,
        .password-step,
        .step-next-wrap {
            display: none;
        }

        .otp-step.is-visible,
        .password-step.is-visible,
        .step-next-wrap.is-visible {
            display: block;
        }

        button.otp-step.is-visible {
            display: inline-block;
        }

        .step-actions {
            gap: 12px;
            justify-content: flex-end;
        }

        .completed-state .mobile-step-summary {
            display: none !important;
        }

        #myTabstep2Content .form-group.d-flex.gap-3 {
            justify-content: flex-end;
        }

        .auth-theme-toggle {
            position: fixed;
            top: 24px;
            right: 24px;
            z-index: 1050;
            width: 54px;
            height: 54px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #EF4923;
            border: 0;
            box-shadow: 0 12px 24px rgba(239, 73, 35, 0.22);
            color: #fff;
            transition: transform .2s ease, background-color .2s ease, box-shadow .2s ease;
        }

        .auth-theme-toggle:hover,
        .auth-theme-toggle:focus {
            background: #d9411d;
            box-shadow: 0 14px 28px rgba(239, 73, 35, 0.28);
            transform: translateY(-1px);
            color: #fff;
        }

        .auth-theme-toggle .material-symbols-outlined {
            font-size: 26px;
            line-height: 1;
        }

        [data-theme="dark"] .auth-theme-toggle {
            background: #F4A261;
            box-shadow: 0 12px 24px rgba(244, 162, 97, 0.22);
        }

        [data-theme="dark"] .auth-theme-toggle:hover,
        [data-theme="dark"] .auth-theme-toggle:focus {
            background: #f08f3e;
            box-shadow: 0 14px 28px rgba(244, 162, 97, 0.28);
        }

        @media (max-width: 991px) {
            .register-card {
                min-height: auto;
            }

            .register-content {
                min-height: auto;
            }

            .wizard-tabs2 {
                display: none !important;
            }

            .mobile-step-summary {
                display: block;
                margin-bottom: 1rem;
            }

            .wizard-step:not(:last-child)::after {
                display: none;
            }

            .wizard-tabs2 .nav-link {
                flex: 1 1 100%;
            }

            .auth-theme-toggle {
                top: 16px;
                right: 16px;
                width: 48px;
                height: 48px;
            }

            .auth-theme-toggle .material-symbols-outlined {
                font-size: 22px;
            }

            .register-card {
                padding-top: 44px !important;
            }

            .step-actions .btn {
                width: 100%;
            }

            .upload-overlay {
                padding: 10px;
            }

            .upload-chip {
                width: 100%;
                justify-content: center;
            }

            #myTabstep2Content .row>[class*="col-"] {
                width: 100%;
                max-width: 100%;
                flex: 0 0 100%;
            }

            #myTabstep2Content .tab-pane {
                padding-top: 4px;
            }

            #myTabstep2Content .form-group.mb-4 {
                margin-bottom: 1rem !important;
            }

            .upload-square {
                min-height: 220px;
                padding: 14px;
            }

            .upload-square {
                max-height: 360px;
            }
        }

        @media (max-width: 575px) {
            .register-card {
                padding-left: 16px !important;
                padding-right: 16px !important;
            }

            .register-content {
                padding-left: 0;
                padding-right: 0;
            }

            .text-center.mb-4 h2 {
                font-size: 20px;
                line-height: 1.35;
            }

            .text-center.mb-4 img {
                max-width: 150px !important;
            }

            .wizard-step .text-start.ms-3 {
                margin-left: 12px !important;
            }

            .wizard-step h4 {
                font-size: 16px;
            }

            .wizard-step p {
                font-size: 13px;
            }
        }

        .register-card .form-control:-webkit-autofill,
        .register-card .form-control:-webkit-autofill:hover,
        .register-card .form-control:-webkit-autofill:focus,
        .register-card .form-select:-webkit-autofill {
            -webkit-text-fill-color: #475569;
            caret-color: #475569;
            box-shadow: 0 0 0 1000px #fff inset;
            transition: background-color 9999s ease-out;
        }

        [data-theme="dark"] .register-shell {
            color-scheme: dark;
        }

        [data-theme="dark"] .register-card p {
            color: #94a3b8 !important;
        }

        [data-theme="dark"] .register-card .wizard-tabs2 .nav-item .nav-link {
            background-color: transparent;
        }

        [data-theme="dark"] .register-card .wizard-step h4 {
            color: #f8fafc;
        }

        [data-theme="dark"] .register-card .wizard-step.active-step h4,
        [data-theme="dark"] .register-card .wizard-step.completed-step h4 {
            color: #EF4923;
        }

        [data-theme="dark"] .register-card .form-control,
        [data-theme="dark"] .register-card .form-select {
            background-color: #1b232d !important;
            border-color: rgba(255, 255, 255, 0.15) !important;
            color: #fff !important;
            color-scheme: dark;
        }

        [data-theme="dark"] .register-card .form-select {
            --bs-form-select-bg-img: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23e2e8f0' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e");
        }

        [data-theme="dark"] .register-card .form-control:focus,
        [data-theme="dark"] .register-card .form-select:focus {
            background-color: #1b232d !important;
            border-color: #EF4923 !important;
            color: #fff !important;
            box-shadow: 0 0 0 0.2rem rgba(239, 73, 35, 0.28);
        }

        [data-theme="dark"] .register-card .form-control.is-invalid,
        [data-theme="dark"] .register-card .form-select.is-invalid {
            border-color: #f87171 !important;
            box-shadow: 0 0 0 0.2rem rgba(248, 113, 113, 0.18);
        }

        [data-theme="dark"] .register-card .form-control:disabled,
        [data-theme="dark"] .register-card .form-control[readonly],
        [data-theme="dark"] .register-card .form-select:disabled,
        [data-theme="dark"] .registration-combobox.is-disabled .form-control {
            background-color: #151c24 !important;
            color: #cbd5e1 !important;
        }

        [data-theme="dark"] .register-card .form-control::placeholder {
            color: #94a3b8;
        }

        [data-theme="dark"] .register-card .form-control:-webkit-autofill,
        [data-theme="dark"] .register-card .form-control:-webkit-autofill:hover,
        [data-theme="dark"] .register-card .form-control:-webkit-autofill:focus,
        [data-theme="dark"] .register-card .form-select:-webkit-autofill {
            -webkit-text-fill-color: #ffffff;
            caret-color: #ffffff;
            box-shadow: 0 0 0 1000px #1b232d inset;
        }

        [data-theme="dark"] .register-card .form-control::file-selector-button {
            background-color: #28333f;
            color: #e2e8f0;
        }

        [data-theme="dark"] .input-icon,
        [data-theme="dark"] .password-toggle-btn {
            color: #cbd5e1;
        }

        [data-theme="dark"] .field-error {
            color: #fca5a5;
        }

        [data-theme="dark"] .register-card .alert-warning {
            background-color: #493624;
            border-color: rgba(255, 224, 176, 0.28);
            color: #ffe0b0;
        }

        [data-theme="dark"] .register-card .text-success {
            color: #86efac !important;
        }

        [data-theme="dark"] .registration-combobox-list {
            background: #1b232d;
            border-color: rgba(255, 255, 255, 0.15);
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.35);
        }

        [data-theme="dark"] .registration-combobox-list li,
        [data-theme="dark"] .registration-combobox-option {
            color: #e2e8f0 !important;
        }

        [data-theme="dark"] .registration-combobox-option:hover,
        [data-theme="dark"] .registration-combobox-option.is-active,
        [data-theme="dark"] .registration-combobox-option:focus {
            background: rgba(239, 73, 35, 0.16);
            color: #ffb39f !important;
        }

        [data-theme="dark"] .registration-combobox-list li.registration-combobox-empty {
            color: #94a3b8 !important;
        }

        [data-theme="dark"] .upload-square {
            background: linear-gradient(180deg, rgba(239, 73, 35, 0.12), rgba(239, 73, 35, 0.04));
            border-color: rgba(239, 73, 35, 0.28);
        }

        [data-theme="dark"] .upload-chip {
            background: rgba(27, 35, 45, 0.96);
            border-color: rgba(239, 73, 35, 0.35);
            box-shadow: 0 10px 24px rgba(0, 0, 0, 0.28);
            color: #ffb39f;
        }

        .wizard-tabs2 .nav-link.is-locked {
            cursor: default;
            pointer-events: none;
        }

        .wizard-tabs2 .nav-link.is-locked .text-start {
            opacity: 0.72;
        }

        .wizard-tabs2 .nav-link.is-locked .step-number,
        #mobileStepNumber {
            opacity: 1;
        }

        .upload-guidance,
        .view-guidelines-link {
            font-size: 13px;
            line-height: 1.5;
        }

        .upload-guidance {
            margin-top: 8px;
            color: #64748b;
        }

        .view-guidelines-link {
            display: inline-block;
            color: #EF4923;
            text-decoration: underline;
            font-weight: 500;
        }

        .guideline-image-modal .modal-dialog {
            max-width: min(960px, calc(100vw - 24px));
            margin: 12px auto;
        }

        .guideline-image-modal .modal-content {
            position: relative;
            background: transparent;
            border: 0;
            box-shadow: none;
            outline: 0;
        }

        .guideline-image-modal img {
            display: block;
            width: 100%;
            max-height: calc(100vh - 24px);
            object-fit: contain;
        }

        .guideline-image-modal-close {
            position: absolute;
            top: 8px;
            right: 8px;
            z-index: 2;
            width: 36px;
            height: 36px;
            border: 0;
            border-radius: 50%;
            background: rgba(15, 23, 42, 0.72);
            color: #fff;
            font-size: 24px;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        [data-theme="dark"] .upload-guidance {
            color: #94a3b8;
        }
    </style>

    <link rel="stylesheet" href="{{ asset('assets/css/feeder-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/feeder-branding.css') }}">
</head>

<body class="bg-body-bg">
    @include('feeder::branding.theme-boot')
    @include('feeder::branding.preloader')

    <div class="container-fluid register-shell">
        <div class="main-content d-flex flex-column p-0">
            <div class="m-lg-auto my-auto w-100 py-4" style="max-width: 1220px;">
                <div class="card bg-white border rounded-10 border-white py-100 pt-4 pb-4 px-md-5 register-card">
                    <div class="p-md-5 p-4 p-lg-0 register-content">
                        <div class="text-center mb-4">
                            <img src="{{ asset('assets/img/feeder.png') }}" alt="Feeder logo" class="img-fluid"
                                style="max-width: 190px; height: auto;">
                            <h2 class="fs-24 fw-semibold mt-3 mb-1">Welcome to Sri Lanka's biggest dropshipping platform
                            </h2>
                            <p class="text-gray-light mb-0">Create your account and complete the verification process.
                            </p>
                        </div>

                        <div class="mobile-step-summary">
                            <div class="d-flex align-items-center gap-3 p-3 rounded-10"
                                style="background: rgba(239, 73, 35, 0.08); border: 1px solid rgba(239, 73, 35, 0.16);">
                                <span id="mobileStepNumber"
                                    class="fs-20 fw-bold text-primary wh-48 bg-primary bg-opacity-10 rounded-circle d-inline-block text-center flex-shrink-0">1</span>
                                <div class="text-start">
                                    <h4 id="mobileStepTitle" class="fs-18 fw-semibold mb-1">Login Verification</h4>
                                    <p id="mobileStepSubtitle" class="text-gray-light mb-0">Account access setup</p>
                                </div>
                            </div>
                        </div>

                        <ul class="nav nav-tabs justify-content-between border-0 mb-4 wizard-tabs2 flex-wrap gap-3"
                            id="myTabstep2" role="tablist">
                            <li class="nav-item wizard-step active-step" role="presentation">
                                <button class="nav-link p-0 d-flex align-items-center active" id="step1-tab"
                                    data-bs-toggle="tab" data-bs-target="#step1-tab-pane" type="button" role="tab"
                                    aria-controls="step1-tab-pane" aria-selected="true" data-step-index="1">
                                    <span
                                        class="fs-20 fw-bold text-primary wh-48 bg-primary bg-opacity-10 rounded-circle d-inline-block step-number">1</span>
                                    <div class="text-start ms-3">
                                        <h4 class="fs-18 fw-semibold">Login Verification</h4>
                                        <p class="text-gray-light mb-0">Account access setup</p>
                                    </div>
                                </button>
                            </li>
                            <li class="nav-item wizard-step" role="presentation">
                                <button class="nav-link p-0 d-flex align-items-center" id="step2-tab"
                                    data-bs-toggle="tab" data-bs-target="#step2-tab-pane" type="button" role="tab"
                                    aria-controls="step2-tab-pane" aria-selected="false" data-step-index="2">
                                    <span
                                        class="fs-20 fw-bold text-primary wh-48 bg-primary bg-opacity-10 rounded-circle d-inline-block step-number">2</span>
                                    <div class="text-start ms-3">
                                        <h4 class="fs-18 fw-semibold">Personal Details</h4>
                                        <p class="text-gray-light mb-0">Identity information</p>
                                    </div>
                                </button>
                            </li>
                            <li class="nav-item wizard-step" role="presentation">
                                <button class="nav-link p-0 d-flex align-items-center" id="step3-tab"
                                    data-bs-toggle="tab" data-bs-target="#step3-tab-pane" type="button"
                                    role="tab" aria-controls="step3-tab-pane" aria-selected="false"
                                    data-step-index="3">
                                    <span
                                        class="fs-20 fw-bold text-primary wh-48 bg-primary bg-opacity-10 rounded-circle d-inline-block step-number">3</span>
                                    <div class="text-start ms-3">
                                        <h4 class="fs-18 fw-semibold">Company Details</h4>
                                        <p class="text-gray-light mb-0">Business profile setup</p>
                                    </div>
                                </button>
                            </li>
                            <li class="nav-item wizard-step" role="presentation">
                                <button class="nav-link p-0 d-flex align-items-center" id="step4-tab"
                                    data-bs-toggle="tab" data-bs-target="#step4-tab-pane" type="button"
                                    role="tab" aria-controls="step4-tab-pane" aria-selected="false"
                                    data-step-index="4">
                                    <span
                                        class="fs-20 fw-bold text-primary wh-48 bg-primary bg-opacity-10 rounded-circle d-inline-block step-number">4</span>
                                    <div class="text-start ms-3">
                                        <h4 class="fs-18 fw-semibold">Finance Details</h4>
                                        <p class="text-gray-light mb-0">Banking information</p>
                                    </div>
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content" id="myTabstep2Content">
                            <div class="tab-pane fade show active" id="step1-tab-pane" role="tabpanel"
                                aria-labelledby="step1-tab" tabindex="0">
                                <h4 class="fs-18 fw-semibold mb-1">Personal Details</h4>
                                <p class="text-gray-light mb-4">Fields marked with * are required.</p>
                                <form id="register-step-1-form">
                                    <div id="stepOneAlert" class="alert alert-warning step-one-alert mb-4"
                                        role="alert"></div>
                                    <div class="row">
                                        <div class="col-lg-12">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16">Contact Number *</label>
                                                <div class="d-flex flex-wrap gap-2 align-items-start">
                                                    <div class="position-relative flex-grow-1">
                                                        <i class="ri-phone-line input-icon"></i>
                                                        <input id="contactNumber" name="phone" type="text"
                                                            class="form-control text-dark h-55 form-control-icon"
                                                            placeholder="Enter 10 digit contact number" maxlength="10"
                                                            inputmode="numeric" autocomplete="tel">
                                                    </div>
                                                    <button type="button" id="sendOtpBtn"
                                                        class="btn btn-primary py-3 px-4 fw-semibold text-white">Send
                                                        OTP</button>
                                                </div>
                                                <div id="contactNumberError" class="field-error"></div>
                                                <div id="otpCooldownHint" class="text-gray-light fs-14 mt-2 d-none"></div>
                                                <div id="phoneVerifiedBadge"
                                                    class="text-success fs-14 fw-semibold mt-2 d-none">
                                                    <i class="ri-checkbox-circle-line me-1"></i>Phone number verified
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-12 otp-step" id="otpStep">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16">Enter OTP *</label>
                                                <div class="d-flex flex-wrap gap-2 align-items-start">
                                                    <div class="position-relative flex-grow-1">
                                                        <i class="ri-key-2-line input-icon"></i>
                                                        <input id="otpCode" name="otp" type="password"
                                                            class="form-control text-dark h-55 form-control-icon"
                                                            placeholder="Enter 6-digit OTP" maxlength="6"
                                                            inputmode="numeric" autocomplete="one-time-code">
                                                    </div>
                                                    <button type="button" id="submitOtpBtn"
                                                        class="btn btn-primary py-3 px-4 fw-semibold text-white otp-step">Verify
                                                        OTP</button>
                                                </div>
                                                <div id="otpCodeError" class="field-error"></div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6 password-step" id="passwordStep">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16">Password *</label>
                                                <div class="position-relative">
                                                    <i class="ri-lock-password-line input-icon"></i>
                                                    <input id="passwordInput" name="password" type="password"
                                                        class="form-control text-dark h-55 form-control-icon"
                                                        placeholder="Create password"
                                                        data-password-match-password="verifyPasswordMatchFeedback">
                                                    <button type="button" class="password-toggle-btn"
                                                        data-password-target="#passwordInput"
                                                        aria-label="Toggle password">
                                                        <i class="ri-eye-off-line"></i>
                                                    </button>
                                                </div>
                                                <div id="passwordInputError" class="field-error"></div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6 password-step" id="verifyPasswordStep">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16">Verify Password *</label>
                                                <div class="position-relative">
                                                    <i class="ri-shield-keyhole-line input-icon"></i>
                                                    <input id="verifyPasswordInput" name="password_confirmation"
                                                        type="password"
                                                        class="form-control text-dark h-55 form-control-icon"
                                                        placeholder="Re-enter password"
                                                        data-password-match-confirmation="verifyPasswordMatchFeedback">
                                                    <button type="button" class="password-toggle-btn"
                                                        data-password-target="#verifyPasswordInput"
                                                        aria-label="Toggle verify password">
                                                        <i class="ri-eye-off-line"></i>
                                                    </button>
                                                </div>
                                                <div id="verifyPasswordInputError" class="field-error"></div>
                                                <div id="verifyPasswordMatchFeedback" class="password-match-feedback"
                                                    data-password-match-feedback="verifyPasswordMatchFeedback"
                                                    hidden aria-live="polite"></div>
                                            </div>
                                        </div>
                                        <div class="col-lg-12">
                                            <div class="form-group d-flex step-actions flex-wrap">
                                                <button type="button" id="activateStep2Btn"
                                                    class="btn btn-primary py-3 px-5 fw-semibold text-white step-next-wrap"
                                                    disabled>
                                                    Next
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>

                            <div class="tab-pane fade" id="step2-tab-pane" role="tabpanel"
                                aria-labelledby="step2-tab" tabindex="0">
                                <h4 class="fs-18 fw-semibold mb-1">Personal Details</h4>
                                <p class="text-gray-light mb-4">Fields marked with * are required.</p>
                                <form id="register-step-2-form">
                                    <div class="row">
                                        <div class="col-lg-6">
                                            <div class="row">
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">First Name *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-user-line input-icon"></i>
                                                            <input id="firstName" name="first_name" type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter first name" maxlength="100"
                                                                autocomplete="given-name">
                                                        </div>
                                                        <div id="firstNameError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Last Name *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-user-line input-icon"></i>
                                                            <input id="lastName" name="last_name" type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter last name" maxlength="100"
                                                                autocomplete="family-name">
                                                        </div>
                                                        <div id="lastNameError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Resident Address *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-map-pin-line input-icon"></i>
                                                            <input id="address" name="address" type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter resident address" maxlength="500"
                                                                autocomplete="street-address">
                                                        </div>
                                                        <div id="addressError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">NIC No *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-id-card-line input-icon"></i>
                                                            <input id="nic" name="nic" type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter NIC number" maxlength="12"
                                                                autocomplete="off">
                                                        </div>
                                                        <div id="nicError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Personal Contact No *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-phone-line input-icon"></i>
                                                            <input id="personalPhone" name="personal_phone"
                                                                type="tel" readonly
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter personal contact number">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="row">
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Personal Image Upload (1:1)
                                                            *</label>
                                                        <div class="upload-square is-upload-locked" id="personalImageUploadBox">
                                                            <img id="personalImagePreview"
                                                                alt="Personal image preview">
                                                            <div class="upload-overlay">
                                                                <div class="upload-chip">
                                                                    <i class="ri-upload-2-line"></i>
                                                                    <span>Upload image</span>
                                                                    <input id="personalImageInput" name="profile_photo"
                                                                        type="file" accept="image/jpeg,image/png,image/webp"
                                                                        disabled tabindex="-1" aria-disabled="true">
                                                                </div>
                                                            </div>
                                                            <div class="upload-box-guide">
                                                                <div class="upload-empty-state text-center">
                                                                    <i class="ri-image-add-line fs-32 d-block mb-2"
                                                                        style="color: #EF4923;"></i>
                                                                    <h5 class="mb-1 fs-16 fw-semibold">Upload square
                                                                        image</h5>
                                                                    <p class="mb-0 text-gray-light fs-14">Preview
                                                                        appears
                                                                        instantly after upload</p>
                                                                </div>
                                                                @include('pages.auth.partials.view-guidelines-link', ['modalId' => 'personalPhotoGuidelineModal'])
                                                            </div>
                                                            <span class="upload-saved-label">Photo saved</span>
                                                        </div>
                                                        <div id="personalImageInputError" class="field-error"></div>
                                                        <p class="upload-guidance mb-0">
                                                            JPG, PNG, or WebP. Maximum file size 2 MB. Square 1:1 aspect ratio.
                                                            Recommended dimensions: 512 × 512 pixels.
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-lg-12">
                                            <div class="form-group d-flex gap-3">
                                                <button type="button"
                                                    class="btn btn-primary bg-primary bg-opacity-10 text-primary py-3 px-5 fw-semibold border-0"
                                                    data-registration-back="1">Back</button>
                                                <button type="button" id="saveStep2Btn"
                                                    class="btn btn-primary py-3 px-5 fw-semibold text-white"
                                                    data-registration-next="3">Next</button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>

                            <div class="tab-pane fade" id="step3-tab-pane" role="tabpanel"
                                aria-labelledby="step3-tab" tabindex="0">
                                <h4 class="fs-18 fw-semibold mb-1">Company Details</h4>
                                <p class="text-gray-light mb-4">Fields marked with * are required.</p>
                                <form id="register-step-3-form">
                                    <div class="row">
                                        <div class="col-lg-6">
                                            <div class="row">
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Company Name *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-building-4-line input-icon"></i>
                                                            <input id="companyName" name="name" type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter company name" maxlength="200"
                                                                autocomplete="organization">
                                                        </div>
                                                        <div id="companyNameError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Company Address *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-map-pin-line input-icon"></i>
                                                            <input id="companyAddress" name="address" type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter company address" maxlength="500"
                                                                autocomplete="street-address">
                                                        </div>
                                                        <div id="companyAddressError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Customer Care Number *</label>
                                                        <div class="position-relative">
                                                            <i class="ri-customer-service-2-line input-icon"></i>
                                                            <input id="customerCarePhone" name="customer_care_phone"
                                                                type="tel"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter customer care number" maxlength="10"
                                                                autocomplete="tel">
                                                        </div>
                                                        <div id="customerCarePhoneError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Company Reg Number
                                                            (Optional)</label>
                                                        <div class="position-relative">
                                                            <i class="ri-hashtag input-icon"></i>
                                                            <input id="companyRegNumber" name="registration_number"
                                                                type="text"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                placeholder="Enter company registration number"
                                                                maxlength="100">
                                                        </div>
                                                        <div id="companyRegNumberError" class="field-error"></div>
                                                    </div>
                                                </div>
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Upload BR (PDF) (Optional)</label>
                                                        <div class="position-relative">
                                                            <i class="ri-file-pdf-line input-icon"></i>
                                                            <input id="brPdfInput" name="business_reg_pdf" type="file"
                                                                class="form-control text-dark h-55 form-control-icon"
                                                                accept=".pdf,application/pdf">
                                                        </div>
                                                        <div id="brPdfInputError" class="field-error"></div>
                                                        <div id="brPdfSavedLabel" class="text-success fs-14 mt-2 d-none">BR document saved</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="row">
                                                <div class="col-lg-12">
                                                    <div class="form-group mb-4">
                                                        <label class="label fs-16">Upload Company Logo (1:1) *</label>
                                                        <div class="upload-square is-upload-locked" id="companyLogoUploadBox">
                                                            <img id="companyLogoPreview" alt="Company logo preview">
                                                            <div class="upload-overlay">
                                                                <div class="upload-chip">
                                                                    <i class="ri-upload-2-line"></i>
                                                                    <span>Upload logo</span>
                                                                    <input id="companyLogoInput" name="logo" type="file"
                                                                        accept="image/jpeg,image/png,image/webp"
                                                                        disabled tabindex="-1" aria-disabled="true">
                                                                </div>
                                                            </div>
                                                            <div class="upload-box-guide">
                                                                <div class="upload-empty-state text-center">
                                                                    <i class="ri-gallery-upload-line fs-32 d-block mb-2"
                                                                        style="color: #EF4923;"></i>
                                                                    <h5 class="mb-1 fs-16 fw-semibold">Upload company
                                                                        logo</h5>
                                                                    <p class="mb-0 text-gray-light fs-14">Square
                                                                        preview shown
                                                                        immediately</p>
                                                                </div>
                                                                @include('pages.auth.partials.view-guidelines-link', ['modalId' => 'companyLogoGuidelineModal'])
                                                            </div>
                                                            <span class="upload-saved-label">Logo saved</span>
                                                        </div>
                                                        <div id="companyLogoInputError" class="field-error"></div>
                                                        <p class="upload-guidance mb-0">
                                                            JPG, PNG, or WebP. Maximum file size 2 MB. Square 1:1 aspect ratio.
                                                            Recommended dimensions: 512 × 512 pixels.
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-lg-12">
                                            <div class="form-group d-flex gap-3">
                                                <button type="button"
                                                    class="btn btn-primary bg-primary bg-opacity-10 text-primary py-3 px-5 fw-semibold border-0"
                                                    data-registration-back="2">Back</button>
                                                <button type="button" id="saveStep3Btn"
                                                    class="btn btn-primary py-3 px-5 fw-semibold text-white"
                                                    data-registration-next="4">Next</button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>

                            <div class="tab-pane fade" id="step4-tab-pane" role="tabpanel"
                                aria-labelledby="step4-tab" tabindex="0">
                                <h4 class="fs-18 fw-semibold mb-1">Finance Details</h4>
                                <p class="text-gray-light mb-4">Fields marked with * are required.</p>
                                <form id="register-step-4-form">
                                    <div class="row">
                                        <div class="col-lg-6">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16">Account Name *</label>
                                                <div class="position-relative">
                                                    <i class="ri-user-3-line input-icon"></i>
                                                    <input id="accountName" type="text"
                                                        class="form-control text-dark h-55 form-control-icon"
                                                        placeholder="Enter account holder name">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16" for="bankComboboxInput">Bank *</label>
                                                <div class="registration-combobox" id="bankCombobox">
                                                    <div class="position-relative">
                                                        <i class="ri-bank-line input-icon"></i>
                                                        <input id="bankComboboxInput" type="text"
                                                            class="form-control text-dark h-55 form-control-icon"
                                                            placeholder="Search or select bank"
                                                            autocomplete="off"
                                                            role="combobox"
                                                            aria-expanded="false"
                                                            aria-autocomplete="list"
                                                            aria-controls="bankComboboxList"
                                                            aria-haspopup="listbox">
                                                    </div>
                                                    <ul id="bankComboboxList" class="registration-combobox-list" role="listbox" hidden></ul>
                                                </div>
                                                <input type="hidden" id="bankName" value="">
                                                <div id="bankSelectError" class="field-error"></div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16" for="branchComboboxInput">Branch *</label>
                                                <div class="registration-combobox is-disabled" id="branchCombobox">
                                                    <div class="position-relative">
                                                        <i class="ri-store-2-line input-icon"></i>
                                                        <input id="branchComboboxInput" type="text"
                                                            class="form-control text-dark h-55 form-control-icon"
                                                            placeholder="Select or search branch"
                                                            autocomplete="off"
                                                            role="combobox"
                                                            aria-expanded="false"
                                                            aria-autocomplete="list"
                                                            aria-controls="branchComboboxList"
                                                            aria-haspopup="listbox"
                                                            disabled>
                                                    </div>
                                                    <ul id="branchComboboxList" class="registration-combobox-list" role="listbox" hidden></ul>
                                                </div>
                                                <input type="hidden" id="branchName" value="">
                                                <div id="branchSelectError" class="field-error"></div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16">Account Number *</label>
                                                <div class="position-relative">
                                                    <i class="ri-numbers-line input-icon"></i>
                                                    <input id="accountNumber" type="text"
                                                        class="form-control text-dark h-55 form-control-icon"
                                                        placeholder="Enter account number">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16" for="bankCode">Bank Code</label>
                                                <div class="position-relative">
                                                    <i class="ri-barcode-box-line input-icon"></i>
                                                    <input id="bankCode" type="text"
                                                        class="form-control text-dark h-55 form-control-icon"
                                                        placeholder="Selected automatically"
                                                        readonly tabindex="-1">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-6">
                                            <div class="form-group mb-4">
                                                <label class="label fs-16" for="branchCode">Branch Code</label>
                                                <div class="position-relative">
                                                    <i class="ri-code-s-slash-line input-icon"></i>
                                                    <input id="branchCode" type="text"
                                                        class="form-control text-dark h-55 form-control-icon"
                                                        placeholder="Selected automatically"
                                                        readonly tabindex="-1">
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-lg-12">
                                            <div class="form-group d-flex gap-3">
                                                <button type="button"
                                                    class="btn btn-primary bg-primary bg-opacity-10 text-primary py-3 px-5 fw-semibold border-0"
                                                    data-registration-back="3">Back</button>
                                                <button type="button" id="completeRegistrationBtn"
                                                    class="btn btn-primary py-3 px-5 fw-semibold text-white">Submit</button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div id="completedMessage"
                            class="completed-message d-none align-items-center justify-content-center py-5">
                            <div class="text-center" style="max-width: 760px;">
                                <h2 class="display-6 fw-bold mb-3" style="color: #EF4923;">
                                    Congratulations! you're successfully registered to Feeder dropshipping platform
                                </h2>
                                <p class="fs-18 text-secondary mb-4" style="line-height: 1.9;">
                                    We will review your information and activate your account within 24 hrs and you will
                                    recieve a text message informing it.
                                </p>
                                <a href="{{ route('login') }}"
                                    class="btn btn-primary fw-semibold text-white px-4 py-3">
                                    Go to Login
                                </a>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <button type="button" class="auth-theme-toggle switch-toggle" id="switch-toggle" aria-label="Toggle color theme">
        <span class="material-symbols-outlined" id="authThemeIcon" aria-hidden="true">dark_mode</span>
    </button>

    @include('pages.auth.partials.guideline-image-modals')

    <!-- Link Of JS File -->
    <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/sidebar-menu.js') }}"></script>
    <script src="{{ asset('assets/js/quill.min.js') }}"></script>
    <script src="{{ asset('assets/js/data-table.js') }}"></script>
    <script src="{{ asset('assets/js/prism.js') }}"></script>
    <script src="{{ asset('assets/js/clipboard.min.js') }}"></script>
    <script src="{{ asset('assets/js/simplebar.min.js') }}"></script>
    <script src="{{ asset('assets/js/apexcharts.min.js') }}"></script>
    <script src="{{ asset('assets/js/echarts.min.js') }}"></script>
    <script src="{{ asset('assets/js/swiper-bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/fullcalendar.main.js') }}"></script>
    <script src="{{ asset('assets/js/jsvectormap.min.js') }}"></script>
    <script src="{{ asset('assets/js/world-merc.js') }}"></script>
    <script src="{{ asset('assets/js/custom/apexcharts.js') }}"></script>
    <script src="{{ asset('assets/js/custom/echarts.js') }}"></script>
    <script src="{{ asset('assets/js/custom/maps.js') }}"></script>
    <script src="{{ asset('assets/js/custom/custom.js') }}"></script>
    <script src="{{ asset('assets/js/password-confirmation-feedback.js') }}"></script>
    <script src="{{ asset('assets/js/image-upload-validation.js') }}"></script>
    @include('feeder::branding.scripts')

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const themeToggleButton = document.getElementById('switch-toggle');
            const authThemeIcon = document.getElementById('authThemeIcon');
            const registerCard = document.querySelector('.register-card');
            const registerContent = document.querySelector('.register-content');
            const wizardTabs = document.getElementById('myTabstep2');
            const wizardContent = document.getElementById('myTabstep2Content');
            const completedMessage = document.getElementById('completedMessage');
            const mobileStepNumber = document.getElementById('mobileStepNumber');
            const mobileStepTitle = document.getElementById('mobileStepTitle');
            const mobileStepSubtitle = document.getElementById('mobileStepSubtitle');
            const stepButtons = Array.from(document.querySelectorAll('#myTabstep2 .nav-link'));
            const stepItems = Array.from(document.querySelectorAll('#myTabstep2 .wizard-step'));
            const stepPanes = Array.from(document.querySelectorAll('#myTabstep2Content .tab-pane'));
            const sendOtpBtn = document.getElementById('sendOtpBtn');
            const submitOtpBtn = document.getElementById('submitOtpBtn');
            const saveStep2Btn = document.getElementById('saveStep2Btn');
            const saveStep3Btn = document.getElementById('saveStep3Btn');
            const activateStep2Btn = document.getElementById('activateStep2Btn');
            const completeRegistrationBtn = document.getElementById('completeRegistrationBtn');
            const stepOneAlert = document.getElementById('stepOneAlert');
            const otpStep = document.getElementById('otpStep');
            const otpCooldownHint = document.getElementById('otpCooldownHint');
            const phoneVerifiedBadge = document.getElementById('phoneVerifiedBadge');
            const passwordStep = document.getElementById('passwordStep');
            const verifyPasswordStep = document.getElementById('verifyPasswordStep');
            const contactNumber = document.getElementById('contactNumber');
            const otpCode = document.getElementById('otpCode');
            const passwordInput = document.getElementById('passwordInput');
            const verifyPasswordInput = document.getElementById('verifyPasswordInput');
            const personalImageInput = document.getElementById('personalImageInput');
            const personalImagePreview = document.getElementById('personalImagePreview');
            const personalImageUploadBox = document.getElementById('personalImageUploadBox');
            const companyLogoInput = document.getElementById('companyLogoInput');
            const companyLogoPreview = document.getElementById('companyLogoPreview');
            const companyLogoUploadBox = document.getElementById('companyLogoUploadBox');
            const brPdfInput = document.getElementById('brPdfInput');
            const brPdfSavedLabel = document.getElementById('brPdfSavedLabel');
            const firstName = document.getElementById('firstName');
            const lastName = document.getElementById('lastName');
            const address = document.getElementById('address');
            const nic = document.getElementById('nic');
            const personalPhone = document.getElementById('personalPhone');
            const companyName = document.getElementById('companyName');
            const companyAddress = document.getElementById('companyAddress');
            const customerCarePhone = document.getElementById('customerCarePhone');
            const companyRegNumber = document.getElementById('companyRegNumber');
            const accountName = document.getElementById('accountName');
            const bankName = document.getElementById('bankName');
            const branchName = document.getElementById('branchName');
            const bankComboboxRoot = document.getElementById('bankCombobox');
            const branchComboboxRoot = document.getElementById('branchCombobox');
            const bankComboboxInput = document.getElementById('bankComboboxInput');
            const branchComboboxInput = document.getElementById('branchComboboxInput');
            const bankComboboxList = document.getElementById('bankComboboxList');
            const branchComboboxList = document.getElementById('branchComboboxList');
            const bankSelectError = document.getElementById('bankSelectError');
            const branchSelectError = document.getElementById('branchSelectError');
            const bankCode = document.getElementById('bankCode');
            const branchCode = document.getElementById('branchCode');
            const accountNumber = document.getElementById('accountNumber');
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const referralCode = @json($referralCode ?? '') || new URLSearchParams(window.location.search).get('ref') || '';
            const stepTwoTab = document.getElementById('step2-tab');
            const bankBranchesUrlTemplate = @json(url('/auth/register/banks/__BANK__/branches'));
            const sriLankaBankOptions = (@json($sriLankaBanks ?? [])).map((bank) => ({
                code: String(bank.bank_code),
                name: String(bank.bank_name),
            }));

            let otpVerified = false;
            let otpRequestInFlight = false;
            let otpVerifyInFlight = false;
            let otpCooldownSeconds = 0;
            let otpCooldownTimer = null;
            let userRegistered = false;
            let stepOneRequiresPassword = false;
            let profilePhotoUuid = null;
            let companyLogoUuid = null;
            let businessRegPdfUuid = null;
            let registeringUserUuid = localStorage.getItem('feeder_reseller_user_uuid') || null;
            let branchLoadToken = 0;
            let branchOptions = [];
            let bankCombobox = null;
            let branchCombobox = null;

            function syncThemeIcon() {
                if (!themeToggleButton || !authThemeIcon) {
                    return;
                }

                authThemeIcon.textContent = document.body.getAttribute('data-theme') === 'dark' ? 'light_mode' : 'dark_mode';
            }

            if (themeToggleButton) {
                themeToggleButton.addEventListener('click', function() {
                    window.requestAnimationFrame(syncThemeIcon);
                });
            }

            function syncMobileSummary(activeIndex) {
                const stepButton = stepButtons[activeIndex - 1];
                const stepNumber = stepItems[activeIndex - 1]?.querySelector('.step-number')?.textContent?.trim() || String(activeIndex);
                const title = stepButton?.querySelector('h4')?.textContent?.trim() || '';
                const subtitle = stepButton?.querySelector('p')?.textContent?.trim() || '';

                if (mobileStepNumber) {
                    mobileStepNumber.textContent = stepNumber;
                }

                if (mobileStepTitle) {
                    mobileStepTitle.textContent = title;
                }

                if (mobileStepSubtitle) {
                    mobileStepSubtitle.textContent = subtitle;
                }
            }

            function syncContainerHeight() {
                if (!registerCard || !registerContent) {
                    return;
                }

                if (window.innerWidth < 992) {
                    registerCard.style.minHeight = 'auto';
                    registerContent.style.minHeight = 'auto';
                    return;
                }

                window.requestAnimationFrame(() => {
                    registerCard.style.minHeight = registerContent.scrollHeight + 'px';
                    registerContent.style.minHeight = 'auto';
                });
            }

            function setStepState(activeIndex) {
                stepItems.forEach((item, index) => {
                    item.classList.toggle('active-step', index + 1 === activeIndex);
                    item.classList.toggle('completed-step', index + 1 < activeIndex);
                });

                stepButtons.forEach((button, index) => {
                    const isActive = index + 1 === activeIndex;
                    button.classList.toggle('active', isActive);
                    button.setAttribute('aria-selected', isActive ? 'true' : 'false');

                    if (isActive) {
                        bootstrap.Tab.getOrCreateInstance(button).show();
                    }
                });

                stepPanes.forEach((pane, index) => {
                    const visible = index + 1 === activeIndex;
                    pane.classList.toggle('show', visible);
                    pane.classList.toggle('active', visible);
                });

                syncStepTabAvailability(activeIndex);
                syncMobileSummary(activeIndex);
                syncContainerHeight();
            }

            function currentRegistrationStep() {
                const activePaneIndex = stepPanes.findIndex((pane) => pane.classList.contains('active'));

                return activePaneIndex >= 0 ? activePaneIndex + 1 : 1;
            }

            function goToRegistrationStep(stepIndex) {
                const button = stepButtons[stepIndex - 1];

                if (!button) {
                    return;
                }

                bootstrap.Tab.getOrCreateInstance(button).show();
                setStepState(stepIndex);
            }

            function syncStepTabAvailability(activeIndex) {
                stepButtons.forEach((button, index) => {
                    const locked = index + 1 > activeIndex;
                    button.classList.toggle('is-locked', locked);
                    button.setAttribute('aria-disabled', locked ? 'true' : 'false');
                    button.setAttribute('tabindex', locked ? '-1' : '0');
                });
            }

            function buildRequestError(payload) {
                const error = new Error(extractErrorMessage(payload));
                error.payload = payload;
                return error;
            }

            function extractErrorMessage(payload) {
                if (payload && typeof payload.message === 'string' && payload.message.length > 0) {
                    return payload.message;
                }

                if (payload && payload.errors && typeof payload.errors === 'object') {
                    const firstField = Object.keys(payload.errors)[0];
                    const firstFieldErrors = payload.errors[firstField];

                    if (Array.isArray(firstFieldErrors) && firstFieldErrors.length > 0) {
                        return firstFieldErrors[0];
                    }
                }

                return 'Request failed. Please try again.';
            }

            async function postRegistration(url, data) {
                const payloadData = Object.assign({}, data, {
                    ref: referralCode,
                    referral_code: referralCode,
                });

                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify(payloadData),
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    throw buildRequestError(payload);
                }

                return payload;
            }

            async function postRegistrationForm(url, formData) {
                if (referralCode) {
                    formData.set('ref', referralCode);
                    formData.set('referral_code', referralCode);
                }

                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    throw buildRequestError(payload);
                }

                return payload;
            }

            async function getRegistrationDraft(uuid) {
                const draftQuery = referralCode
                    ? ('?ref=' + encodeURIComponent(referralCode))
                    : '';
                const response = await fetch(`{{ url('/auth/register/draft') }}/${uuid}${draftQuery}`, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    throw buildRequestError(payload);
                }

                return payload.draft;
            }

            function showComboboxError(errorNode, inputEl, message) {
                if (inputEl) {
                    inputEl.classList.add('is-invalid');
                }

                if (errorNode) {
                    errorNode.textContent = message || '';
                    errorNode.classList.toggle('is-visible', Boolean(message));
                }
            }

            function clearComboboxError(errorNode, inputEl) {
                if (inputEl) {
                    inputEl.classList.remove('is-invalid');
                }

                if (errorNode) {
                    errorNode.textContent = '';
                    errorNode.classList.remove('is-visible');
                }
            }

            function createSearchableCombobox({
                root,
                input,
                list,
                getItems,
                onSelect,
                onInvalidate,
                emptyMessage = 'No matches found',
            }) {
                let activeIndex = -1;
                let openItems = [];
                let selected = null;

                function setOpen(open) {
                    if (open) {
                        list.hidden = false;
                        input.setAttribute('aria-expanded', 'true');
                    } else {
                        list.hidden = true;
                        input.setAttribute('aria-expanded', 'false');
                        activeIndex = -1;
                    }
                }

                function highlight(index) {
                    activeIndex = index;
                    Array.from(list.querySelectorAll('.registration-combobox-option')).forEach((el, i) => {
                        el.classList.toggle('is-active', i === activeIndex);
                    });
                }

                function render(items) {
                    openItems = items;
                    list.innerHTML = '';

                    if (!items.length) {
                        const empty = document.createElement('li');
                        empty.className = 'registration-combobox-empty';
                        empty.textContent = emptyMessage;
                        list.appendChild(empty);
                        setOpen(true);
                        return;
                    }

                    items.forEach((item) => {
                        const li = document.createElement('li');
                        li.setAttribute('role', 'presentation');
                        const button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'registration-combobox-option';
                        button.setAttribute('role', 'option');
                        button.textContent = item.name;
                        button.addEventListener('mousedown', (event) => {
                            event.preventDefault();
                            choose(item);
                        });
                        li.appendChild(button);
                        list.appendChild(li);
                    });

                    setOpen(true);
                    highlight(-1);
                }

                function filterAndShow() {
                    if (input.disabled) {
                        return;
                    }

                    const query = input.value.trim().toLowerCase();
                    const items = getItems().filter((item) => !query || item.name.toLowerCase().includes(query));
                    render(items);
                }

                function choose(item) {
                    selected = {
                        code: String(item.code),
                        name: String(item.name),
                    };
                    input.value = selected.name;
                    setOpen(false);
                    onSelect(selected);
                }

                function invalidateSelection() {
                    if (selected && input.value.trim() === selected.name) {
                        return;
                    }

                    const hadSelection = selected !== null;
                    selected = null;

                    if (hadSelection || input.value.trim() !== '') {
                        onInvalidate();
                    }
                }

                input.addEventListener('input', () => {
                    invalidateSelection();
                    filterAndShow();
                });

                input.addEventListener('focus', () => {
                    if (!input.disabled) {
                        filterAndShow();
                    }
                });

                input.addEventListener('keydown', (event) => {
                    if (input.disabled) {
                        return;
                    }

                    const options = list.querySelectorAll('.registration-combobox-option');

                    if (event.key === 'ArrowDown') {
                        event.preventDefault();
                        if (list.hidden) {
                            filterAndShow();
                        }
                        highlight(Math.min(activeIndex + 1, options.length - 1));
                    } else if (event.key === 'ArrowUp') {
                        event.preventDefault();
                        highlight(Math.max(activeIndex - 1, 0));
                    } else if (event.key === 'Enter') {
                        if (!list.hidden && activeIndex >= 0 && openItems[activeIndex]) {
                            event.preventDefault();
                            choose(openItems[activeIndex]);
                        }
                    } else if (event.key === 'Escape') {
                        setOpen(false);
                    }
                });

                document.addEventListener('click', (event) => {
                    if (!root.contains(event.target)) {
                        setOpen(false);
                    }
                });

                return {
                    setDisabled(disabled) {
                        input.disabled = disabled;
                        root.classList.toggle('is-disabled', disabled);
                        if (disabled) {
                            setOpen(false);
                        }
                    },
                    clear() {
                        selected = null;
                        input.value = '';
                        setOpen(false);
                    },
                    setSelected(item) {
                        if (!item) {
                            this.clear();
                            return;
                        }

                        selected = {
                            code: String(item.code),
                            name: String(item.name),
                        };
                        input.value = selected.name;
                        setOpen(false);
                    },
                    getSelected() {
                        return selected;
                    },
                    setPlaceholder(text) {
                        input.placeholder = text;
                    },
                };
            }

            function clearBranchSelection(placeholderText = 'Select or search branch') {
                branchOptions = [];

                if (branchCombobox) {
                    branchCombobox.clear();
                    branchCombobox.setDisabled(true);
                    branchCombobox.setPlaceholder(placeholderText);
                }

                if (branchName) {
                    branchName.value = '';
                }

                if (branchCode) {
                    branchCode.value = '';
                }

                clearComboboxError(branchSelectError, branchComboboxInput);
            }

            async function loadBranchesForBank(selectedBankCode, preferredBranchCode = null) {
                clearBranchSelection('Loading branches...');

                if (!selectedBankCode || !branchCombobox) {
                    clearBranchSelection('Select or search branch');
                    return;
                }

                const requestToken = ++branchLoadToken;
                let url = bankBranchesUrlTemplate.replace('__BANK__', encodeURIComponent(selectedBankCode));
                if (referralCode) {
                    url += (url.includes('?') ? '&' : '?') + 'ref=' + encodeURIComponent(referralCode);
                }

                try {
                    const response = await fetch(url, {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });
                    const payload = await response.json().catch(() => ({}));

                    if (requestToken !== branchLoadToken) {
                        return;
                    }

                    if (!response.ok) {
                        throw buildRequestError(payload);
                    }

                    branchOptions = (payload.branches || []).map((branch) => ({
                        code: String(branch.branch_code),
                        name: String(branch.branch_name),
                    }));

                    branchCombobox.setDisabled(false);
                    branchCombobox.setPlaceholder(
                        branchOptions.length ? 'Select or search branch' : 'No branches available'
                    );

                    if (preferredBranchCode) {
                        const preferred = branchOptions.find((branch) => branch.code === String(preferredBranchCode));
                        if (preferred) {
                            branchCombobox.setSelected(preferred);
                            applyBranchSelection(preferred);
                        }
                    }
                } catch (error) {
                    if (requestToken !== branchLoadToken) {
                        return;
                    }

                    clearBranchSelection('Unable to load branches');
                    showComboboxError(
                        branchSelectError,
                        branchComboboxInput,
                        error.message || 'Unable to load branches.'
                    );
                }
            }

            function applyBankSelection(selected) {
                if (bankCode) {
                    bankCode.value = selected.code;
                }

                if (bankName) {
                    bankName.value = selected.name;
                }

                clearComboboxError(bankSelectError, bankComboboxInput);
                clearBranchSelection('Loading branches...');
                loadBranchesForBank(selected.code);
            }

            function invalidateBankSelection() {
                if (bankCode) {
                    bankCode.value = '';
                }

                if (bankName) {
                    bankName.value = '';
                }

                clearBranchSelection('Select or search branch');
            }

            function applyBranchSelection(selected) {
                if (branchCode) {
                    branchCode.value = selected.code;
                }

                if (branchName) {
                    branchName.value = selected.name;
                }

                clearComboboxError(branchSelectError, branchComboboxInput);
            }

            function invalidateBranchSelection() {
                if (branchCode) {
                    branchCode.value = '';
                }

                if (branchName) {
                    branchName.value = '';
                }
            }

            async function restoreBankDraft(bank) {
                if (!bank || !bankCombobox) {
                    return;
                }

                const draftBankCode = bank.bank_code ? String(bank.bank_code) : '';
                const draftBranchCode = bank.branch_code ? String(bank.branch_code) : '';

                if (!draftBankCode) {
                    return;
                }

                const matchedBank = sriLankaBankOptions.find((item) => item.code === draftBankCode) || {
                    code: draftBankCode,
                    name: bank.bank_name || draftBankCode,
                };

                bankCombobox.setSelected(matchedBank);

                if (bankCode) {
                    bankCode.value = matchedBank.code;
                }

                if (bankName) {
                    bankName.value = matchedBank.name;
                }

                await loadBranchesForBank(matchedBank.code, draftBranchCode || null);
            }

            function setFieldError(field, message) {
                const errorNode = document.getElementById(`${field.id}Error`);
                field.classList.add('is-invalid');

                if (errorNode) {
                    errorNode.textContent = message;
                    errorNode.classList.add('is-visible');
                }
            }

            function clearFieldError(field) {
                const errorNode = document.getElementById(`${field.id}Error`);
                field.classList.remove('is-invalid');

                if (errorNode) {
                    errorNode.textContent = '';
                    errorNode.classList.remove('is-visible');
                }
            }

            function clearStepOneValidation() {
                [contactNumber, otpCode, passwordInput, verifyPasswordInput].forEach(clearFieldError);
            }

            function showStepOneAlert(message) {
                if (!stepOneAlert || !message) {
                    return;
                }

                stepOneAlert.textContent = message;
                stepOneAlert.classList.add('is-visible');
            }

            function hideStepOneAlert() {
                if (!stepOneAlert) {
                    return;
                }

                stepOneAlert.textContent = '';
                stepOneAlert.classList.remove('is-visible');
            }

            function showOtpSection() {
                otpStep.classList.add('is-visible');
                submitOtpBtn.classList.add('is-visible');
                sendOtpBtn.textContent = otpCooldownSeconds > 0 ? ('Resend in ' + otpCooldownSeconds + 's') : 'Resend OTP';
            }

            function showVerifiedBadge(visible) {
                if (!phoneVerifiedBadge) {
                    return;
                }

                phoneVerifiedBadge.classList.toggle('d-none', !visible);
            }

            function updateCooldownHint() {
                if (!otpCooldownHint) {
                    return;
                }

                if (otpCooldownSeconds > 0) {
                    otpCooldownHint.textContent = 'You can resend OTP in ' + otpCooldownSeconds + ' seconds.';
                    otpCooldownHint.classList.remove('d-none');
                    sendOtpBtn.textContent = 'Resend in ' + otpCooldownSeconds + 's';
                } else {
                    otpCooldownHint.classList.add('d-none');
                    otpCooldownHint.textContent = '';
                    if (otpStep.classList.contains('is-visible') && !otpVerified) {
                        sendOtpBtn.textContent = 'Resend OTP';
                    } else if (!otpVerified) {
                        sendOtpBtn.textContent = 'Send OTP';
                    }
                }
            }

            function startOtpCooldown(seconds) {
                otpCooldownSeconds = Math.max(0, Number(seconds) || 0);
                if (otpCooldownTimer) {
                    clearInterval(otpCooldownTimer);
                    otpCooldownTimer = null;
                }

                updateCooldownHint();
                updateStepOneControls();

                if (otpCooldownSeconds <= 0) {
                    return;
                }

                otpCooldownTimer = setInterval(function() {
                    otpCooldownSeconds = Math.max(0, otpCooldownSeconds - 1);
                    updateCooldownHint();
                    updateStepOneControls();

                    if (otpCooldownSeconds <= 0 && otpCooldownTimer) {
                        clearInterval(otpCooldownTimer);
                        otpCooldownTimer = null;
                    }
                }, 1000);
            }

            function showPasswordSection() {
                passwordStep.classList.add('is-visible');
                verifyPasswordStep.classList.add('is-visible');
                activateStep2Btn.classList.add('is-visible');
            }

            function hidePasswordSection() {
                passwordStep.classList.remove('is-visible');
                verifyPasswordStep.classList.remove('is-visible');
                passwordInput.value = '';
                verifyPasswordInput.value = '';
                clearFieldError(passwordInput);
                clearFieldError(verifyPasswordInput);
                if (typeof window.refreshPasswordConfirmationFeedback === 'function') {
                    window.refreshPasswordConfirmationFeedback();
                }
            }

            function persistRegistrationUuid(uuid) {
                registeringUserUuid = uuid || null;

                if (registeringUserUuid) {
                    localStorage.setItem('feeder_reseller_user_uuid', registeringUserUuid);
                } else {
                    localStorage.removeItem('feeder_reseller_user_uuid');
                }
            }

            function validatePhoneField() {
                const normalized = contactNumber.value.replace(/\D/g, '').slice(0, 10);
                contactNumber.value = normalized;

                if (normalized.length === 0) {
                    setFieldError(contactNumber, 'Contact number is required.');
                    return false;
                }

                if (!/^\d{10}$/.test(normalized)) {
                    setFieldError(contactNumber, 'Enter a valid 10 digit contact number.');
                    return false;
                }

                clearFieldError(contactNumber);
                return true;
            }

            function validateOtpField() {
                otpCode.value = otpCode.value.replace(/\D/g, '').slice(0, 6);

                if (!otpStep.classList.contains('is-visible')) {
                    clearFieldError(otpCode);
                    return true;
                }

                if (otpCode.value.length === 0) {
                    setFieldError(otpCode, 'OTP is required.');
                    return false;
                }

                if (!/^\d{6}$/.test(otpCode.value)) {
                    setFieldError(otpCode, 'Enter the 6-digit OTP.');
                    return false;
                }

                clearFieldError(otpCode);
                return true;
            }

            function validatePasswordField() {
                if (!stepOneRequiresPassword) {
                    clearFieldError(passwordInput);
                    return true;
                }

                if (passwordInput.value.length === 0) {
                    setFieldError(passwordInput, 'Password is required.');
                    return false;
                }

                if (passwordInput.value.length < 8) {
                    setFieldError(passwordInput, 'Password must be at least 8 characters.');
                    return false;
                }

                clearFieldError(passwordInput);
                return true;
            }

            function validatePasswordConfirmationField() {
                if (!stepOneRequiresPassword) {
                    clearFieldError(verifyPasswordInput);
                    return true;
                }

                if (verifyPasswordInput.value.length === 0) {
                    setFieldError(verifyPasswordInput, 'Please confirm your password.');
                    return false;
                }

                if (passwordInput.value !== verifyPasswordInput.value) {
                    setFieldError(verifyPasswordInput, 'Passwords do not match.');
                    return false;
                }

                clearFieldError(verifyPasswordInput);
                return true;
            }

            function applyStepOneServerErrors(payload) {
                const errors = payload?.errors;

                if (!errors || typeof errors !== 'object') {
                    return;
                }

                if (Array.isArray(errors.phone) && errors.phone[0]) {
                    setFieldError(contactNumber, errors.phone[0]);
                }

                if (Array.isArray(errors.otp) && errors.otp[0]) {
                    setFieldError(otpCode, errors.otp[0]);
                }

                if (Array.isArray(errors.password) && errors.password[0]) {
                    setFieldError(passwordInput, errors.password[0]);
                }

                if (Array.isArray(errors.password_confirmation) && errors.password_confirmation[0]) {
                    setFieldError(verifyPasswordInput, errors.password_confirmation[0]);
                }
            }

            function updateStepOneControls() {
                const phoneValid = /^\d{10}$/.test(contactNumber.value);
                const otpVisible = otpStep.classList.contains('is-visible');
                const otpValid = /^\d{6}$/.test(otpCode.value);
                const passwordValid = !stepOneRequiresPassword || (
                    passwordInput.value.length >= 8 &&
                    verifyPasswordInput.value.length > 0 &&
                    passwordInput.value === verifyPasswordInput.value
                );

                sendOtpBtn.disabled = !phoneValid || contactNumber.disabled || otpCooldownSeconds > 0
                    || otpRequestInFlight || otpVerified;
                submitOtpBtn.disabled = !otpVisible || !otpValid || otpCode.disabled || otpVerifyInFlight || otpVerified;
                activateStep2Btn.disabled = !(otpVerified && userRegistered) && !(otpVerified && stepOneRequiresPassword && passwordValid);
            }

            function moveToStepTwo() {
                if (!stepTwoTab) {
                    return;
                }

                bootstrap.Tab.getOrCreateInstance(stepTwoTab).show();
                setStepState(2);
            }

            function finalizeVerifiedStepOne(phone, options = {}) {
                const requiresPassword = Boolean(options.requiresPassword);

                contactNumber.value = phone;
                contactNumber.disabled = true;
                otpCode.disabled = true;
                otpVerified = true;
                stepOneRequiresPassword = requiresPassword;
                showVerifiedBadge(true);

                if (personalPhone) {
                    personalPhone.value = phone;
                }

                showOtpSection();
                sendOtpBtn.classList.add('d-none');
                submitOtpBtn.classList.add('d-none');
                activateStep2Btn.classList.add('is-visible');

                if (requiresPassword) {
                    userRegistered = false;
                    showPasswordSection();
                } else {
                    userRegistered = true;
                    hidePasswordSection();
                }

                updateStepOneControls();
            }

            function resetStepOneFlow() {
                otpVerified = false;
                userRegistered = false;
                stepOneRequiresPassword = false;
                persistRegistrationUuid(null);
                otpCode.value = '';
                otpCode.disabled = false;
                contactNumber.disabled = false;
                sendOtpBtn.classList.remove('d-none');
                submitOtpBtn.classList.remove('d-none');
                submitOtpBtn.classList.remove('is-visible');
                otpStep.classList.remove('is-visible');
                hidePasswordSection();
                activateStep2Btn.classList.remove('is-visible');
                showVerifiedBadge(false);
                sendOtpBtn.textContent = 'Send OTP';
                updateStepOneControls();
            }

            function applySavedProfilePhoto(uuid) {
                profilePhotoUuid = uuid;
                personalImageUploadBox.classList.add('has-saved-photo');
                clearFieldError(personalImageInput);
            }

            function applySavedCompanyLogo(uuid) {
                companyLogoUuid = uuid;
                companyLogoUploadBox.classList.add('has-saved-photo');
                clearFieldError(companyLogoInput);
            }

            function applySavedBusinessRegPdf(uuid) {
                businessRegPdfUuid = uuid || null;

                if (brPdfSavedLabel) {
                    brPdfSavedLabel.classList.toggle('d-none', !businessRegPdfUuid);
                }

                if (brPdfInput) {
                    clearFieldError(brPdfInput);
                }
            }

            function clearStepTwoValidation() {
                [firstName, lastName, address, nic, personalImageInput].forEach(clearFieldError);
            }

            function clearStepThreeValidation() {
                [companyName, companyAddress, customerCarePhone, companyRegNumber, companyLogoInput, brPdfInput]
                    .filter(Boolean)
                    .forEach(clearFieldError);
            }

            function validateFirstNameField() {
                const value = firstName.value.trim();
                firstName.value = value;

                if (value.length === 0) {
                    setFieldError(firstName, 'First name is required.');
                    return false;
                }

                clearFieldError(firstName);
                return true;
            }

            function validateLastNameField() {
                const value = lastName.value.trim();
                lastName.value = value;

                if (value.length === 0) {
                    setFieldError(lastName, 'Last name is required.');
                    return false;
                }

                clearFieldError(lastName);
                return true;
            }

            function validateAddressField() {
                const value = address.value.trim();

                if (value.length === 0) {
                    setFieldError(address, 'Residential address is required.');
                    return false;
                }

                clearFieldError(address);
                return true;
            }

            function validateNicField() {
                nic.value = nic.value.toUpperCase().replace(/[^0-9VX]/g, '').slice(0, 12);

                if (nic.value.length === 0) {
                    setFieldError(nic, 'NIC number is required.');
                    return false;
                }

                if (!/^([0-9]{9}[VX]|[0-9]{12})$/.test(nic.value)) {
                    setFieldError(nic, 'Enter a valid NIC number.');
                    return false;
                }

                clearFieldError(nic);
                return true;
            }

            async function validateProfilePhotoField() {
                const hasNewPhoto = personalImageInput.files && personalImageInput.files[0];

                if (!hasNewPhoto && !profilePhotoUuid) {
                    setFieldError(personalImageInput, 'Profile photo is required.');
                    return false;
                }

                if (hasNewPhoto) {
                    const errorMessage = await window.FeederImageUpload.validateImageFile(personalImageInput.files[0], {
                        typeMessage: 'Profile photo must be a JPG, PNG, or WebP image.',
                        sizeMessage: 'Maximum profile photo size is 2 MB.',
                        ratioMessage: 'Profile photo must use a 1:1 square aspect ratio.',
                        requireSquare: true
                    });

                    if (errorMessage) {
                        setFieldError(personalImageInput, errorMessage);
                        return false;
                    }
                }

                clearFieldError(personalImageInput);
                return true;
            }

            async function validateStepTwoForm() {
                address.value = address.value.trim();
                const firstNameValid = validateFirstNameField();
                const lastNameValid = validateLastNameField();
                const addressValid = validateAddressField();
                const nicValid = validateNicField();
                const photoValid = await validateProfilePhotoField();

                return firstNameValid && lastNameValid && addressValid && nicValid && photoValid;
            }

            function applyStepTwoServerErrors(payload) {
                const errors = payload?.errors;

                if (!errors || typeof errors !== 'object') {
                    return;
                }

                if (Array.isArray(errors.first_name) && errors.first_name[0]) {
                    setFieldError(firstName, errors.first_name[0]);
                }

                if (Array.isArray(errors.last_name) && errors.last_name[0]) {
                    setFieldError(lastName, errors.last_name[0]);
                }

                if (Array.isArray(errors.address) && errors.address[0]) {
                    setFieldError(address, errors.address[0]);
                }

                if (Array.isArray(errors.nic) && errors.nic[0]) {
                    setFieldError(nic, errors.nic[0]);
                }

                if (Array.isArray(errors.profile_photo) && errors.profile_photo[0]) {
                    setFieldError(personalImageInput, errors.profile_photo[0]);
                }

                if (Array.isArray(errors.profile_photo_uuid) && errors.profile_photo_uuid[0]) {
                    setFieldError(personalImageInput, errors.profile_photo_uuid[0]);
                }

                if (Array.isArray(errors.user_uuid) && errors.user_uuid[0]) {
                    alert(errors.user_uuid[0]);
                }
            }

            function fillPersonalDraft(personal) {
                if (!personal) {
                    return;
                }

                firstName.value = personal.first_name || '';
                lastName.value = personal.last_name || '';
                address.value = personal.address || '';
                nic.value = personal.nic || '';

                if (personal.profile_photo) {
                    applySavedProfilePhoto(personal.profile_photo);
                }
            }

            function fillCompanyDraft(company) {
                if (!company) {
                    return;
                }

                companyName.value = company.name || '';
                companyAddress.value = company.address || '';
                customerCarePhone.value = company.customer_care_phone || '';

                if (companyRegNumber) {
                    companyRegNumber.value = company.registration_number || '';
                }

                if (company.logo_uuid) {
                    applySavedCompanyLogo(company.logo_uuid);
                }

                if (company.business_reg_pdf_uuid) {
                    applySavedBusinessRegPdf(company.business_reg_pdf_uuid);
                }
            }

            function fillBankDraft(bank) {
                if (!bank) {
                    return;
                }

                accountName.value = bank.account_name || '';
                accountNumber.value = bank.account_number || '';
                restoreBankDraft(bank);
            }

            function validateCompanyNameField() {
                const value = companyName.value.trim();

                if (value.length === 0) {
                    setFieldError(companyName, 'Company name is required.');
                    return false;
                }

                clearFieldError(companyName);
                return true;
            }

            function validateCompanyAddressField() {
                const value = companyAddress.value.trim();

                if (value.length === 0) {
                    setFieldError(companyAddress, 'Company address is required.');
                    return false;
                }

                clearFieldError(companyAddress);
                return true;
            }

            function validateCustomerCarePhoneField() {
                const normalized = customerCarePhone.value.replace(/\D/g, '').slice(0, 10);
                customerCarePhone.value = normalized;

                if (normalized.length === 0) {
                    setFieldError(customerCarePhone, 'Customer care number is required.');
                    return false;
                }

                if (!/^\d{10}$/.test(normalized)) {
                    setFieldError(customerCarePhone, 'Enter a valid 10 digit customer care number.');
                    return false;
                }

                clearFieldError(customerCarePhone);
                return true;
            }

            async function validateCompanyLogoField() {
                const hasNewLogo = companyLogoInput.files && companyLogoInput.files[0];

                if (!hasNewLogo && !companyLogoUuid) {
                    setFieldError(companyLogoInput, 'Company logo is required.');
                    return false;
                }

                if (hasNewLogo) {
                    const errorMessage = await window.FeederImageUpload.validateImageFile(companyLogoInput.files[0], {
                        typeMessage: 'Company logo must be a JPG, PNG, or WebP image.',
                        sizeMessage: 'Maximum company logo size is 2 MB.',
                        ratioMessage: 'Company logo must use a 1:1 square aspect ratio.',
                        requireSquare: true
                    });

                    if (errorMessage) {
                        setFieldError(companyLogoInput, errorMessage);
                        return false;
                    }
                }

                clearFieldError(companyLogoInput);
                return true;
            }

            function validateBusinessRegPdfField() {
                if (!brPdfInput) {
                    return true;
                }

                const hasNewPdf = brPdfInput.files && brPdfInput.files[0];

                if (!hasNewPdf) {
                    clearFieldError(brPdfInput);
                    return true;
                }

                const file = brPdfInput.files[0];

                if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
                    setFieldError(brPdfInput, 'Business registration document must be a PDF.');
                    return false;
                }

                if (file.size > 10 * 1024 * 1024) {
                    setFieldError(brPdfInput, 'Maximum business registration document size is 10MB.');
                    return false;
                }

                clearFieldError(brPdfInput);
                return true;
            }

            async function validateStepThreeForm() {
                companyName.value = companyName.value.trim();
                companyAddress.value = companyAddress.value.trim();
                const nameValid = validateCompanyNameField();
                const addressValid = validateCompanyAddressField();
                const phoneValid = validateCustomerCarePhoneField();
                const logoValid = await validateCompanyLogoField();
                const brValid = validateBusinessRegPdfField();

                return nameValid && addressValid && phoneValid && logoValid && brValid;
            }

            function applyStepThreeServerErrors(payload) {
                const errors = payload?.errors;

                if (!errors || typeof errors !== 'object') {
                    return;
                }

                if (Array.isArray(errors.name) && errors.name[0]) {
                    setFieldError(companyName, errors.name[0]);
                }

                if (Array.isArray(errors.address) && errors.address[0]) {
                    setFieldError(companyAddress, errors.address[0]);
                }

                if (Array.isArray(errors.customer_care_phone) && errors.customer_care_phone[0]) {
                    setFieldError(customerCarePhone, errors.customer_care_phone[0]);
                }

                if (Array.isArray(errors.registration_number) && errors.registration_number[0] && companyRegNumber) {
                    setFieldError(companyRegNumber, errors.registration_number[0]);
                }

                if (Array.isArray(errors.logo) && errors.logo[0]) {
                    setFieldError(companyLogoInput, errors.logo[0]);
                }

                if (Array.isArray(errors.logo_uuid) && errors.logo_uuid[0]) {
                    setFieldError(companyLogoInput, errors.logo_uuid[0]);
                }

                if (Array.isArray(errors.business_reg_pdf) && errors.business_reg_pdf[0] && brPdfInput) {
                    setFieldError(brPdfInput, errors.business_reg_pdf[0]);
                }

                if (Array.isArray(errors.business_reg_pdf_uuid) && errors.business_reg_pdf_uuid[0] && brPdfInput) {
                    setFieldError(brPdfInput, errors.business_reg_pdf_uuid[0]);
                }

                if (Array.isArray(errors.user_uuid) && errors.user_uuid[0]) {
                    alert(errors.user_uuid[0]);
                }
            }

            async function resumeRegistrationProgress(preferredStep = null) {
                if (!registeringUserUuid) {
                    return;
                }

                const draft = await getRegistrationDraft(registeringUserUuid);

                if (draft.registration_submitted || draft.user?.status === 'PENDING') {
                    showCompletedState();
                    return;
                }

                if (draft.user?.phone) {
                    finalizeVerifiedStepOne(draft.user.phone, {
                        requiresPassword: false,
                    });
                }

                fillPersonalDraft(draft.personal);
                fillCompanyDraft(draft.company);
                fillBankDraft(draft.bank);

                const targetStep = Number(preferredStep || draft.current_step || 2);
                setStepState(Math.min(Math.max(targetStep, 2), 4));
            }

            async function loadRegistrationDraft() {
                if (!registeringUserUuid) {
                    return;
                }

                try {
                    await resumeRegistrationProgress();
                } catch (error) {
                    persistRegistrationUuid(null);
                    profilePhotoUuid = null;
                    companyLogoUuid = null;
                    businessRegPdfUuid = null;
                }
            }

            function updatePreview(input, preview, box) {
                const file = input.files && input.files[0];

                if (!file) {
                    preview.removeAttribute('src');
                    box.classList.remove('has-preview');
                    return;
                }

                const reader = new FileReader();
                reader.onload = function(event) {
                    preview.src = event.target.result;
                    box.classList.add('has-preview');
                };
                reader.readAsDataURL(file);
            }

            document.addEventListener('click', function(event) {
                const button = event.target.closest('#myTabstep2 .nav-link');

                if (!button) {
                    return;
                }

                const targetStep = Number(button.getAttribute('data-step-index')) || 1;

                if (targetStep > currentRegistrationStep()) {
                    event.preventDefault();
                    event.stopPropagation();
                    event.stopImmediatePropagation();
                }
            }, true);

            stepButtons.forEach((button) => {
                button.addEventListener('shown.bs.tab', function() {
                    const index = Number(button.getAttribute('data-step-index')) || 1;
                    setStepState(index);
                });
            });

            document.querySelectorAll('[data-registration-back]').forEach((button) => {
                button.addEventListener('click', function(event) {
                    event.preventDefault();
                    goToRegistrationStep(Number(button.getAttribute('data-registration-back')) || 1);
                });
            });

            contactNumber.addEventListener('input', function() {
                hideStepOneAlert();
                validatePhoneField();
                otpVerified = false;
                userRegistered = false;
                stepOneRequiresPassword = false;
                otpCode.disabled = false;
                sendOtpBtn.classList.remove('d-none');
                submitOtpBtn.classList.remove('d-none');
                hidePasswordSection();
                activateStep2Btn.classList.remove('is-visible');
                showVerifiedBadge(false);
                updateStepOneControls();
            });

            contactNumber.addEventListener('blur', validatePhoneField);
            otpCode.addEventListener('input', function() {
                validateOtpField();
                updateStepOneControls();
            });
            otpCode.addEventListener('blur', validateOtpField);

            passwordInput.addEventListener('input', function() {
                validatePasswordField();
                validatePasswordConfirmationField();
                updateStepOneControls();
            });

            verifyPasswordInput.addEventListener('input', function() {
                validatePasswordConfirmationField();
                updateStepOneControls();
            });

            sendOtpBtn.addEventListener('click', async function() {
                hideStepOneAlert();
                clearStepOneValidation();

                if (otpRequestInFlight || otpCooldownSeconds > 0 || otpVerified) {
                    return;
                }

                if (!validatePhoneField()) {
                    contactNumber.focus();
                    updateStepOneControls();
                    return;
                }

                otpRequestInFlight = true;
                sendOtpBtn.disabled = true;
                otpVerified = false;
                userRegistered = false;
                stepOneRequiresPassword = false;
                showVerifiedBadge(false);

                try {
                    const response = await postRegistration('{{ route('reseller.registration.send-otp') }}', {
                        phone: contactNumber.value,
                    });

                    showOtpSection();
                    startOtpCooldown(response.resend_available_in || 60);
                } catch (error) {
                    applyStepOneServerErrors(error.payload);
                    alert(error.message);
                } finally {
                    otpRequestInFlight = false;
                    updateStepOneControls();
                }
            });

            submitOtpBtn.addEventListener('click', async function() {
                hideStepOneAlert();
                clearFieldError(otpCode);

                if (otpVerifyInFlight || otpVerified) {
                    return;
                }

                const phoneValid = validatePhoneField();
                const otpValid = validateOtpField();

                if (!phoneValid || !otpValid) {
                    if (!phoneValid) {
                        contactNumber.focus();
                    } else {
                        otpCode.focus();
                    }

                    updateStepOneControls();
                    return;
                }

                otpVerifyInFlight = true;
                submitOtpBtn.disabled = true;

                try {
                    const response = await postRegistration('{{ route('reseller.registration.verify-otp') }}', {
                        phone: contactNumber.value,
                        otp: otpCode.value,
                    });

                    if (response.alert_message) {
                        showStepOneAlert(response.alert_message);
                    }

                    if (response.can_proceed === false) {
                        resetStepOneFlow();
                        return;
                    }

                    if (response.user_uuid) {
                        persistRegistrationUuid(response.user_uuid);
                    }

                    if (response.registration_submitted) {
                        showCompletedState();
                        return;
                    }

                    finalizeVerifiedStepOne(contactNumber.value, {
                        requiresPassword: !response.password_is_set,
                    });

                    if (response.password_is_set) {
                        try {
                            await resumeRegistrationProgress(response.current_step);
                        } catch (draftError) {
                            moveToStepTwo();
                        }
                    }
                } catch (error) {
                    otpVerified = false;
                    showVerifiedBadge(false);
                    applyStepOneServerErrors(error.payload);
                    alert(error.message);
                } finally {
                    otpVerifyInFlight = false;
                    updateStepOneControls();
                }
            });

            activateStep2Btn.addEventListener('click', async function() {
                hideStepOneAlert();
                clearFieldError(passwordInput);
                clearFieldError(verifyPasswordInput);

                if (activateStep2Btn.disabled) {
                    return;
                }

                if (!stepOneRequiresPassword) {
                    try {
                        await resumeRegistrationProgress();
                    } catch (error) {
                        moveToStepTwo();
                    }
                    return;
                }

                const passwordValid = validatePasswordField();
                const confirmationValid = validatePasswordConfirmationField();

                if (!passwordValid || !confirmationValid) {
                    if (!passwordValid) {
                        passwordInput.focus();
                    } else {
                        verifyPasswordInput.focus();
                    }

                    updateStepOneControls();
                    return;
                }

                activateStep2Btn.disabled = true;

                try {
                    const response = await postRegistration('{{ route('reseller.registration.user') }}', {
                        phone: contactNumber.value,
                        password: passwordInput.value,
                        password_confirmation: verifyPasswordInput.value,
                        ref: referralCode,
                        referral_code: referralCode,
                    });

                    persistRegistrationUuid(response.user.uuid);
                    userRegistered = true;
                    stepOneRequiresPassword = false;

                    if (personalPhone) {
                        personalPhone.value = contactNumber.value;
                    }

                    moveToStepTwo();
                } catch (error) {
                    applyStepOneServerErrors(error.payload);
                    alert(error.message);
                } finally {
                    updateStepOneControls();
                }
            });

            [firstName, lastName, address].forEach((field) => {
                field.addEventListener('input', function() {
                    if (field === firstName) {
                        validateFirstNameField();
                    } else if (field === lastName) {
                        validateLastNameField();
                    } else {
                        validateAddressField();
                    }
                });

                field.addEventListener('blur', function() {
                    if (field === firstName) {
                        validateFirstNameField();
                    } else if (field === lastName) {
                        validateLastNameField();
                    } else {
                        address.value = address.value.trim();
                        validateAddressField();
                    }
                });
            });

            nic.addEventListener('input', validateNicField);
            nic.addEventListener('blur', validateNicField);

            async function savePersonalDetails() {
                const formData = new FormData();
                formData.append('user_uuid', registeringUserUuid);
                formData.append('first_name', firstName.value.trim());
                formData.append('last_name', lastName.value.trim());
                formData.append('address', address.value.trim());
                formData.append('nic', nic.value.trim().toUpperCase());

                const hasNewPhoto = personalImageInput.files && personalImageInput.files[0];

                if (hasNewPhoto) {
                    formData.append('profile_photo', personalImageInput.files[0]);
                } else if (profilePhotoUuid) {
                    formData.append('profile_photo_uuid', profilePhotoUuid);
                }

                const response = await postRegistrationForm('{{ route('reseller.registration.personal') }}', formData);

                if (response.profile?.profile_photo) {
                    applySavedProfilePhoto(response.profile.profile_photo);
                }
            }

            async function saveCompanyDetails() {
                const formData = new FormData();
                formData.append('user_uuid', registeringUserUuid);
                formData.append('name', companyName.value.trim());
                formData.append('address', companyAddress.value.trim());
                formData.append('customer_care_phone', customerCarePhone.value.trim());

                if (companyRegNumber && companyRegNumber.value.trim()) {
                    formData.append('registration_number', companyRegNumber.value.trim());
                }

                const hasNewLogo = companyLogoInput.files && companyLogoInput.files[0];
                const hasNewBr = brPdfInput && brPdfInput.files && brPdfInput.files[0];

                if (hasNewLogo) {
                    formData.append('logo', companyLogoInput.files[0]);
                } else if (companyLogoUuid) {
                    formData.append('logo_uuid', companyLogoUuid);
                }

                if (hasNewBr) {
                    formData.append('business_reg_pdf', brPdfInput.files[0]);
                } else if (businessRegPdfUuid) {
                    formData.append('business_reg_pdf_uuid', businessRegPdfUuid);
                }

                const response = await postRegistrationForm('{{ route('reseller.registration.company') }}', formData);

                if (response.company?.logo_uuid) {
                    applySavedCompanyLogo(response.company.logo_uuid);
                }

                if (response.company?.business_reg_pdf_uuid) {
                    applySavedBusinessRegPdf(response.company.business_reg_pdf_uuid);
                }
            }

            function focusFirstInvalidField(fields) {
                const invalidField = fields.find((field) => field && field.classList.contains('is-invalid'));

                if (invalidField) {
                    invalidField.focus();
                }
            }

            if (saveStep2Btn) {
                saveStep2Btn.addEventListener('click', function() {
                    if (!registeringUserUuid) {
                        alert('Please complete Step 1 first.');
                        return;
                    }

                    goToRegistrationStep(3);
                });
            }

            if (saveStep3Btn) {
                saveStep3Btn.addEventListener('click', function() {
                    if (!registeringUserUuid) {
                        alert('Please complete previous steps first.');
                        return;
                    }

                    goToRegistrationStep(4);
                });
            }

            function showCompletedState() {
                if (wizardTabs) {
                    wizardTabs.classList.add('d-none');
                }

                if (wizardContent) {
                    wizardContent.classList.add('d-none');
                }

                if (registerContent) {
                    registerContent.classList.add('completed-state');
                }

                if (mobileStepNumber) {
                    mobileStepNumber.textContent = '4';
                }

                if (mobileStepTitle) {
                    mobileStepTitle.textContent = 'Completed';
                }

                if (mobileStepSubtitle) {
                    mobileStepSubtitle.textContent = 'Registration finished';
                }

                if (completedMessage) {
                    completedMessage.classList.remove('d-none');
                    completedMessage.classList.add('d-flex');
                }

                syncContainerHeight();
            }

            bankCombobox = createSearchableCombobox({
                root: bankComboboxRoot,
                input: bankComboboxInput,
                list: bankComboboxList,
                getItems: () => sriLankaBankOptions,
                onSelect: applyBankSelection,
                onInvalidate: invalidateBankSelection,
                emptyMessage: 'No matching banks',
            });

            branchCombobox = createSearchableCombobox({
                root: branchComboboxRoot,
                input: branchComboboxInput,
                list: branchComboboxList,
                getItems: () => branchOptions,
                onSelect: applyBranchSelection,
                onInvalidate: invalidateBranchSelection,
                emptyMessage: 'No matching branches',
            });
            branchCombobox.setDisabled(true);

            if (completeRegistrationBtn) {
                completeRegistrationBtn.addEventListener('click', async function() {
                    if (!registeringUserUuid) {
                        alert('Please complete previous steps first.');
                        return;
                    }

                    clearStepTwoValidation();
                    clearStepThreeValidation();

                    if (!(await validateStepTwoForm())) {
                        goToRegistrationStep(2);
                        focusFirstInvalidField([firstName, lastName, address, nic, personalImageInput]);
                        return;
                    }

                    if (!(await validateStepThreeForm())) {
                        goToRegistrationStep(3);
                        focusFirstInvalidField([companyName, companyAddress, customerCarePhone, companyLogoInput, brPdfInput]);
                        return;
                    }

                    const selectedBank = bankCombobox ? bankCombobox.getSelected() : null;
                    const selectedBranch = branchCombobox ? branchCombobox.getSelected() : null;

                    if (!accountName.value.trim() || !accountNumber.value.trim() || !selectedBank || !selectedBranch) {
                        if (!selectedBank) {
                            showComboboxError(bankSelectError, bankComboboxInput, 'Bank selection is required.');
                        }
                        if (!selectedBranch) {
                            showComboboxError(branchSelectError, branchComboboxInput, 'Branch selection is required.');
                        }
                        alert('Please fill out required finance details.');
                        return;
                    }

                    completeRegistrationBtn.disabled = true;
                    try {
                        try {
                            await savePersonalDetails();
                        } catch (error) {
                            applyStepTwoServerErrors(error.payload);
                            goToRegistrationStep(2);
                            throw error;
                        }

                        try {
                            await saveCompanyDetails();
                        } catch (error) {
                            applyStepThreeServerErrors(error.payload);
                            goToRegistrationStep(3);
                            throw error;
                        }

                        await postRegistration('{{ route('reseller.registration.bank') }}', {
                            user_uuid: registeringUserUuid,
                            account_name: accountName.value.trim(),
                            bank_name: selectedBank.name,
                            branch_name: selectedBranch.name,
                            bank_code: selectedBank.code,
                            branch_code: selectedBranch.code,
                            account_number: accountNumber.value.trim(),
                        });

                        await postRegistration('{{ route('reseller.registration.submit') }}', {
                            user_uuid: registeringUserUuid,
                            ref: referralCode,
                            referral_code: referralCode,
                        });

                        showCompletedState();
                    } catch (error) {
                        alert(error.message);
                    } finally {
                        completeRegistrationBtn.disabled = false;
                    }
                });
            }

            document.querySelectorAll('.password-toggle-btn').forEach((button) => {
                button.addEventListener('click', function() {
                    const target = document.querySelector(this.dataset.passwordTarget);
                    const icon = this.querySelector('i');
                    const isPassword = target.type === 'password';
                    target.type = isPassword ? 'text' : 'password';
                    icon.classList.toggle('ri-eye-line', isPassword);
                    icon.classList.toggle('ri-eye-off-line', !isPassword);
                });
            });

            function unlockGuidelineImageUpload(input, box) {
                if (!input || !box) {
                    return;
                }

                input.disabled = false;
                input.removeAttribute('tabindex');
                input.setAttribute('aria-disabled', 'false');
                box.classList.remove('is-upload-locked');
            }

            document.getElementById('personalPhotoGuidelineModal')?.addEventListener('shown.bs.modal', function() {
                unlockGuidelineImageUpload(personalImageInput, personalImageUploadBox);
            });

            document.getElementById('companyLogoGuidelineModal')?.addEventListener('shown.bs.modal', function() {
                unlockGuidelineImageUpload(companyLogoInput, companyLogoUploadBox);
            });

            personalImageInput.addEventListener('change', async function() {
                if (personalImageInput.disabled) {
                    personalImageInput.value = '';
                    return;
                }

                const isValid = await validateProfilePhotoField();

                if (!isValid && personalImageInput.files && personalImageInput.files[0]) {
                    const errorMessage = document.getElementById('personalImageInputError').textContent;
                    personalImageInput.value = '';
                    updatePreview(personalImageInput, personalImagePreview, personalImageUploadBox);
                    setFieldError(personalImageInput, errorMessage);
                    return;
                }

                updatePreview(personalImageInput, personalImagePreview, personalImageUploadBox);
            });

            [companyName, companyAddress].forEach((field) => {
                field.addEventListener('input', function() {
                    if (field === companyName) {
                        validateCompanyNameField();
                    } else {
                        validateCompanyAddressField();
                    }
                });

                field.addEventListener('blur', function() {
                    if (field === companyName) {
                        companyName.value = companyName.value.trim();
                        validateCompanyNameField();
                    } else {
                        companyAddress.value = companyAddress.value.trim();
                        validateCompanyAddressField();
                    }
                });
            });

            customerCarePhone.addEventListener('input', validateCustomerCarePhoneField);
            customerCarePhone.addEventListener('blur', validateCustomerCarePhoneField);

            companyLogoInput.addEventListener('change', async function() {
                if (companyLogoInput.disabled) {
                    companyLogoInput.value = '';
                    return;
                }

                const isValid = await validateCompanyLogoField();

                if (!isValid && companyLogoInput.files && companyLogoInput.files[0]) {
                    const errorMessage = document.getElementById('companyLogoInputError').textContent;
                    companyLogoInput.value = '';
                    updatePreview(companyLogoInput, companyLogoPreview, companyLogoUploadBox);
                    setFieldError(companyLogoInput, errorMessage);
                    return;
                }

                updatePreview(companyLogoInput, companyLogoPreview, companyLogoUploadBox);
            });

            if (brPdfInput) {
                brPdfInput.addEventListener('change', validateBusinessRegPdfField);
            }

            window.addEventListener('resize', syncContainerHeight);

            setStepState(1);
            updateStepOneControls();
            syncThemeIcon();
            syncMobileSummary(1);
            syncContainerHeight();
            loadRegistrationDraft();
        });
    </script>
</body>

</html>
