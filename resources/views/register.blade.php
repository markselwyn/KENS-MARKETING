<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Registration - Ken's Marketing DSS</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gradient-to-br from-pink-50 via-slate-50 to-blue-100 font-sans antialiased text-gray-800 min-h-screen flex items-center justify-center p-4">

    <!-- Main Split-Screen Container -->
    <div class="flex flex-col md:flex-row w-full max-w-4xl bg-white rounded-3xl shadow-[0_20px_60px_-15px_rgba(0,0,0,0.5)] overflow-hidden min-h-[600px] animate-fade-in">
        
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
                    Staff<br>Access
                </h1>
                <p class="text-blue-100 text-sm leading-relaxed max-w-xs font-light">
                    Submit your details to request access to the portal. Once submitted, please wait for System Administrator approval.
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
                
                <h2 class="text-xl font-semibold text-gray-800 mb-6">Create your account</h2>

                <!-- Global Error Alert Box -->
                @if ($errors->any())
                    <div class="p-3 mb-5 text-sm text-red-700 bg-red-50 border border-red-200 rounded-lg flex items-center gap-2 animate-pulse">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <!-- The Exact Same Form Logic -->
                <form action="{{ route('register.post') }}" method="POST" class="space-y-4">
                    @csrf
                    
                    <!-- Name Field -->
                    <div>
                        <label for="name" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Full Name</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-regular fa-user text-gray-400"></i>
                            </div>
                            <input type="text" id="name" name="name" value="{{ old('name') }}" class="w-full pl-10 pr-4 py-3 bg-gray-50 border {{ $errors->has('name') ? 'border-red-400 focus:ring-red-500' : 'border-gray-200 focus:ring-navy-700' }} rounded-xl text-sm focus:outline-none focus:ring-2 focus:bg-white transition-all shadow-sm" placeholder="John Doe" required autofocus>
                        </div>
                    </div>

                    <!-- Email Field -->
                    <div>
                        <label for="email" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Email Address</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-regular fa-envelope text-gray-400"></i>
                            </div>
                            <input type="email" id="email" name="email" value="{{ old('email') }}" class="w-full pl-10 pr-4 py-3 bg-gray-50 border {{ $errors->has('email') ? 'border-red-400 focus:ring-red-500' : 'border-gray-200 focus:ring-navy-700' }} rounded-xl text-sm focus:outline-none focus:ring-2 focus:bg-white transition-all shadow-sm" placeholder="staff@kensmarketing.com" required>
                        </div>
                    </div>

                    <!-- Password Field -->
                    <div>
                        <label for="password" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-solid fa-lock text-gray-400"></i>
                            </div>
                            <input type="password" id="password" name="password" class="w-full pl-10 pr-4 py-3 bg-gray-50 border {{ $errors->has('password') ? 'border-red-400 focus:ring-red-500' : 'border-gray-200 focus:ring-navy-700' }} rounded-xl text-sm focus:outline-none focus:ring-2 focus:bg-white transition-all shadow-sm" placeholder="Min. 8 characters" required>
                        </div>
                    </div>

                    <!-- Confirm Password Field -->
                    <div>
                        <label for="password_confirmation" class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Confirm Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <i class="fa-solid fa-check-double text-gray-400"></i>
                            </div>
                            <input type="password" id="password_confirmation" name="password_confirmation" class="w-full pl-10 pr-4 py-3 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-navy-700 focus:bg-white transition-all shadow-sm" placeholder="Retype password" required>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" class="w-full flex justify-center items-center gap-2 py-3 px-4 bg-[#0ea5e9] hover:bg-[#0284c7] text-white rounded-xl shadow-md hover:shadow-lg text-sm font-semibold transition-all mt-6">
                        Request Access
                        <i class="fa-solid fa-arrow-right text-xs"></i>
                    </button>
                </form>

                <!-- Back to Login Link -->
                <div class="mt-8 pt-6 border-t border-gray-100 text-center flex items-center justify-center gap-2">
                    <p class="text-xs text-gray-500">Already have an account?</p>
                    <a href="{{ route('login') }}" class="text-xs font-semibold text-navy-700 hover:text-navy-900 hover:underline transition-colors">
                        Sign in here
                    </a>
                </div>

            </div>
        </div>
    </div>
</body>
</html>