<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Ken's Marketing DSS</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gradient-to-br from-pink-50 via-slate-50 to-blue-100 font-sans antialiased text-gray-800 min-h-screen flex items-center justify-center p-4">

    <!-- Main Split-Screen Container -->
    <div class="flex flex-col md:flex-row w-full max-w-4xl bg-white rounded-3xl shadow-[0_20px_60px_-15px_rgba(0,0,0,0.5)] overflow-hidden min-h-[550px] animate-fade-in">
        
        <!-- ========================================== -->
        <!-- LEFT PANEL: Branding & Glassmorphism       -->
        <!-- ========================================== -->
        <div class="md:w-5/12 bg-gradient-to-br from-navy-900 via-blue-900 to-blue-800 relative p-10 text-white flex flex-col justify-between overflow-hidden">
            
            <!-- Soft Lighting / Ambient Blob Effects -->
            <div class="absolute top-0 right-0 w-64 h-64 bg-white/10 rounded-full blur-3xl -mr-20 -mt-20 pointer-events-none"></div>
            <div class="absolute bottom-0 left-0 w-48 h-48 bg-blue-400/20 rounded-full blur-2xl -ml-10 -mb-10 pointer-events-none"></div>
            <div class="absolute top-1/2 left-1/2 transform -translate-x-1/2 -translate-y-1/2 w-full h-1/2 bg-indigo-500/10 blur-3xl pointer-events-none"></div>
            
            <div class="relative z-10">
                <!-- Premium Glassmorphism Logo Container -->
                <div class="flex items-center gap-3 mb-12">
                    <div class="p-1.5 bg-white/10 backdrop-blur-md border border-white/20 rounded-xl shadow-2xl">
                        <img src="{{ asset('images/logo.png') }}" alt="Ken's Marketing Logo" class="h-10 w-10 object-contain rounded-lg">
                    </div>
                    <span class="text-lg font-bold tracking-wide text-white drop-shadow-md">Ken's Marketing</span>
                </div>

                <h1 class="text-4xl md:text-5xl font-bold leading-tight mb-4 mt-8 drop-shadow-sm">
                    Secure<br>Reset
                </h1>
                <p class="text-blue-100 text-sm leading-relaxed max-w-xs font-light">
                    Create a strong new password to regain access to the Decision Support System.
                </p>
            </div>
            
            <!-- Decorative minimal line element -->
            <div class="relative z-10 mt-12 hidden md:block">
                <div class="w-12 h-1 bg-white/30 rounded-full"></div>
            </div>
        </div>

        <!-- ========================================== -->
        <!-- RIGHT PANEL: Unaltered Form Logic          -->
        <!-- ========================================== -->
        <div class="md:w-7/12 p-8 md:p-12 flex flex-col justify-center bg-white relative">
            <div class="max-w-md w-full mx-auto">
                
                <h2 class="text-xl font-semibold text-gray-800 mb-6">Create New Password</h2>

                <form action="{{ route('password.update') }}" method="POST" class="space-y-5">
                    @csrf
                    
                    <!-- Hidden Token Required by Laravel -->
                    <input type="hidden" name="token" value="{{ $token }}">

                    <!-- Global Error Alert Box -->
                    @if ($errors->any())
                        <div class="p-3 mb-4 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg flex items-start gap-2 animate-pulse">
                            <i class="fa-solid fa-circle-exclamation mt-0.5"></i>
                            <ul class="list-disc pl-4 space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <!-- Email Field (Read-Only) -->
                    <div>
                        <label for="email" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Email Address</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-regular fa-envelope text-gray-400"></i>
                            </div>
                            <input type="email" id="email" name="email" value="{{ old('email', $email) }}" class="w-full pl-10 pr-4 py-3 bg-gray-100 border border-gray-200 rounded-xl text-sm text-gray-500 cursor-not-allowed shadow-sm" readonly required>
                        </div>
                    </div>

                    <!-- New Password Field -->
                    <div>
                        <label for="password" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">New Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-solid fa-lock text-gray-400"></i>
                            </div>
                            <input type="password" id="password" name="password" class="w-full pl-10 pr-11 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white transition-all shadow-sm" placeholder="••••••••" required autofocus>
                            <button type="button" class="password-toggle absolute inset-y-0 right-0 px-3.5 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none" data-target="password" aria-label="Show new password" aria-pressed="false">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                        
                        <!-- Preserved Password Validation UI -->
                        <div class="mt-2 space-y-1 text-xs" aria-live="polite">
                            <p id="length-requirement" class="text-gray-500"><i class="hidden" aria-hidden="true"></i>At least 8 characters (<span id="character-count">0</span>/8)</p>
                            <p id="match-requirement" class="text-gray-500"><i class="hidden" aria-hidden="true"></i>Both password fields match</p>
                        </div>
                    </div>

                    <!-- Confirm Password Field -->
                    <div>
                        <label for="password_confirmation" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Confirm Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-solid fa-shield-check text-gray-400"></i>
                            </div>
                            <input type="password" id="password_confirmation" name="password_confirmation" class="w-full pl-10 pr-11 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white transition-all shadow-sm" placeholder="••••••••" required>
                            <button type="button" class="password-toggle absolute inset-y-0 right-0 px-3.5 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none" data-target="password_confirmation" aria-label="Show password confirmation" aria-pressed="false">
                                <i class="fa-regular fa-eye" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" class="w-full flex justify-center items-center gap-2 py-3 px-4 bg-navy-900 hover:bg-navy-800 text-white rounded-xl shadow-md hover:shadow-lg text-sm font-semibold transition-all mt-6">
                        Update Password & Login
                        <i class="fa-solid fa-arrow-right-to-bracket text-xs"></i>
                    </button>
                </form>
                
            </div>
        </div>
    </div>

    <!-- Preserved Exact Same JavaScript Logic -->
    <script>
        const password = document.getElementById('password');
        const confirmation = document.getElementById('password_confirmation');
        const characterCount = document.getElementById('character-count');
        const lengthRequirement = document.getElementById('length-requirement');
        const matchRequirement = document.getElementById('match-requirement');

        function setRequirementState(element, satisfied) {
            element.classList.toggle('text-gray-500', !satisfied);
            element.classList.toggle('text-green-700', satisfied);
            element.querySelector('i').className = satisfied
                ? 'fa-solid fa-circle-check mr-1'
                : 'hidden';
        }

        function updatePasswordPreview() {
            characterCount.textContent = Math.min(password.value.length, 8);
            setRequirementState(lengthRequirement, password.value.length >= 8);
            setRequirementState(matchRequirement, confirmation.value.length > 0 && password.value === confirmation.value);
        }

        document.querySelectorAll('.password-toggle').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.target);
                const isVisible = input.type === 'text';
                input.type = isVisible ? 'password' : 'text';
                button.setAttribute('aria-pressed', String(!isVisible));
                button.setAttribute('aria-label', `${isVisible ? 'Show' : 'Hide'} ${button.dataset.target === 'password' ? 'new password' : 'password confirmation'}`);
                button.querySelector('i').className = isVisible ? 'fa-regular fa-eye' : 'fa-solid fa-eye-slash';
            });
        });

        password.addEventListener('input', updatePasswordPreview);
        confirmation.addEventListener('input', updatePasswordPreview);
    </script>
</body>
</html>