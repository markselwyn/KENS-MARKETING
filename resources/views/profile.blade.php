@extends('layouts.app')

@section('title', 'My Profile - Ken\'s Marketing')
@section('header_title', 'My Profile')

@section('content')
<div class="profile-overview animate-fade-in">
    <h1 class="sr-only">My Profile</h1>

    @if(session('success'))
        <div class="profile-notice bg-white border border-green-100" role="status">
            <i class="fa-solid fa-circle-check text-green-600" aria-hidden="true"></i>
            <p>{{ session('success') }}</p>
        </div>
    @endif

    @if($errors->any())
        <div class="profile-notice profile-error-summary bg-white border border-red-100" role="alert">
            <i class="fa-solid fa-triangle-exclamation text-red-600" aria-hidden="true"></i>
            <div><p>Please correct the following:</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form id="profileForm" action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PATCH')

        <section class="profile-banner" aria-label="Account overview">
            <svg class="profile-banner-wave" viewBox="0 0 700 220" preserveAspectRatio="none" aria-hidden="true">
                <path d="M0 220C220 195 280 15 700 0V220Z" fill="#1278c9" opacity=".22"/>
                <path d="M0 220C250 65 410 250 700 45V220Z" fill="#168bda" opacity=".2"/>
                <path d="M80 220C340 110 400 215 700 120V220Z" fill="#48b5ff" opacity=".09"/>
            </svg>
            <div class="profile-avatar">
                <div class="profile-avatar-frame">
                    @if($user->profile_photo_path)
                        <img id="profile-photo-preview" src="{{ route('profile.photo') }}" alt="Your profile photo"><span id="profile-photo-initials" class="hidden">{{ \Illuminate\Support\Str::substr($user->name, 0, 2) }}</span>
                    @else
                        <img id="profile-photo-preview" alt="Selected profile photo preview" class="hidden"><span id="profile-photo-initials">{{ \Illuminate\Support\Str::substr($user->name, 0, 2) }}</span>
                    @endif
                </div>
                <button type="button" class="profile-camera" onclick="document.getElementById('profile_photo').click()" aria-label="Choose profile photo"><i class="fa-solid fa-camera" aria-hidden="true"></i></button>
                <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="previewProfilePhoto(event)">
            </div>
            <div class="profile-identity">
                <div class="profile-name-row"><h2>{{ $user->name }}</h2><span class="profile-role" aria-label="{{ strtolower(trim($user->role)) }} account">{{ strtolower(trim($user->role)) }}</span></div>
                <p class="profile-email">{{ $user->email }}</p>
                <p class="profile-member"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Member since {{ \Carbon\Carbon::parse($user->created_at)->format('F Y') }}</p>
                <p id="selected-photo-name" class="profile-selected-photo hidden" aria-live="polite"></p>
            </div>
            <div class="profile-photo-action">
                <button type="button" id="change-profile-photo" onclick="document.getElementById('profile_photo').click()"><i class="fa-solid fa-camera" aria-hidden="true"></i> Change Photo</button>
                <p>JPG, PNG or WebP · Up to 2 MB</p>
            </div>
        </section>

        <div class="profile-details-grid">
            <section class="profile-card bg-white" aria-labelledby="profileInformationTitle">
                <div class="profile-card-heading">
                    <div class="profile-section-icon" aria-hidden="true"><i class="fa-solid fa-id-badge"></i></div>
                    <div><h3 id="profileInformationTitle">Profile Information</h3><p>Update your personal details and profile picture.</p></div>
                </div>
                <div class="profile-card-body">
                    <div class="profile-field">
                        <label for="name">Full name</label>
                        <div class="profile-input">
                            <i class="fa-solid fa-user" aria-hidden="true"></i>
                            <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}" maxlength="255" autocomplete="name" required aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @error('name') aria-describedby="name-error" @enderror>
                        </div>
                        @error('name')<p id="name-error" class="profile-field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="profile-field">
                        <label for="email">Email address</label>
                        <div class="profile-input">
                            <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                            <input type="email" id="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" autocomplete="email" required aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" aria-describedby="email-help @error('email') email-error @enderror">
                        </div>
                        <p id="email-help" class="profile-field-help">Used for signing in and password recovery.</p>
                        @error('email')<p id="email-error" class="profile-field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </section>

            <aside id="account-settings" class="profile-card bg-white scroll-mt-24" aria-labelledby="profileSecurityTitle">
                <div class="profile-card-heading">
                    <div class="profile-section-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
                    <div><h3 id="profileSecurityTitle">Security Settings</h3><p>Keep your account secure with a strong password.</p></div>
                </div>
                <div class="profile-card-body">
                    @foreach([
                        ['current_password', 'Current password', 'current-password', 'Enter your current password'],
                        ['password', 'New password', 'new-password', 'Enter a new password'],
                        ['password_confirmation', 'Confirm new password', 'new-password', 'Confirm your new password'],
                    ] as [$field, $label, $autocomplete, $placeholder])
                        <div class="profile-field">
                            <label for="{{ $field }}">{{ $label }}</label>
                            <div class="profile-input">
                                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                <input type="password" id="{{ $field }}" name="{{ $field }}" autocomplete="{{ $autocomplete }}" placeholder="{{ $placeholder }}" @if($field !== 'current_password') minlength="8" @endif aria-invalid="{{ $errors->has($field) ? 'true' : 'false' }}" aria-describedby="password-help @error($field) {{ $field }}-error @enderror">
                                <button type="button" class="profile-password-toggle" data-password-toggle="{{ $field }}" aria-controls="{{ $field }}" aria-label="Show {{ strtolower($label) }}" aria-pressed="false"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
                            </div>
                            @error($field)<p id="{{ $field }}-error" class="profile-field-error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <p id="password-help" class="profile-security-note"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i><span>Enter your current password to change your email or password. Leave the new password fields blank to keep your current password.</span></p>
                </div>
            </aside>
        </div>
        <div class="profile-save">
            <button type="submit" class="profile-primary"><i class="fa-solid fa-check" aria-hidden="true"></i> Save Changes</button>
            <p>Your details, photo, and any password changes are saved together.</p>
        </div>
    </form>
</div>

<script>
    let selectedProfilePhotoUrl;
    function previewProfilePhoto(event) {
        const file = event.target.files[0];
        if (!file) return;
        if (selectedProfilePhotoUrl) URL.revokeObjectURL(selectedProfilePhotoUrl);
        selectedProfilePhotoUrl = URL.createObjectURL(file);
        const preview = document.getElementById('profile-photo-preview');
        preview.src = selectedProfilePhotoUrl;
        preview.classList.remove('hidden');
        document.getElementById('profile-photo-initials').classList.add('hidden');
        const fileName = document.getElementById('selected-photo-name');
        fileName.textContent = 'Selected: ' + file.name + ' — save changes to apply.';
        fileName.classList.remove('hidden');
    }

    document.querySelectorAll('[data-password-toggle]').forEach(button => {
        button.addEventListener('click', () => {
            const input = document.getElementById(button.dataset.passwordToggle);
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(reveal));
            button.setAttribute('aria-label', (reveal ? 'Hide ' : 'Show ') + document.querySelector('label[for="' + input.id + '"]').textContent.toLowerCase());
            button.querySelector('i').className = reveal ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
        });
    });
</script>
@endsection
