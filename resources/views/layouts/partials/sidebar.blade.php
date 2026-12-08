
<div id="kt_aside" class="aside aside-dark aside-hoverable" data-kt-drawer="true" data-kt-drawer-name="aside"
    data-kt-drawer-activate="{default: true, lg: false}" data-kt-drawer-overlay="true"
    data-kt-drawer-width="{default:'200px', '300px': '250px'}" data-kt-drawer-direction="start"
    data-kt-drawer-toggle="#kt_aside_mobile_toggle">
    <!--begin::Brand-->
    <div class="aside-logo flex-column-auto" id="kt_aside_logo">
        <!--begin::Logo-->
        <div class="d-flex w-100 justify-content-center">
            <a href="#">
                <img alt="Logo" src="{{ asset('assets\media\logos\logo-full.png') }}" class="h-50px logo" />
            </a>
        </div>
        <!--end::Logo-->
        <!--begin::Aside toggler-->
        <div id="kt_aside_toggle" class="btn btn-icon w-auto px-0 btn-active-color-primary aside-toggle"
            data-kt-toggle="true" data-kt-toggle-state="active" data-kt-toggle-target="body"
            data-kt-toggle-name="aside-minimize">
            <!--begin::Svg Icon | path: icons/duotune/arrows/arr079.svg-->
            <span class="svg-icon svg-icon-1 rotate-180">
                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none">
                    <path opacity="0.5"
                        d="M14.2657 11.4343L18.45 7.25C18.8642 6.83579 18.8642 6.16421 18.45 5.75C18.0358 5.33579 17.3642 5.33579 16.95 5.75L11.4071 11.2929C11.0166 11.6834 11.0166 12.3166 11.4071 12.7071L16.95 18.25C17.3642 18.6642 18.0358 18.6642 18.45 18.25C18.8642 17.8358 18.8642 17.1642 18.45 16.75L14.2657 12.5657C13.9533 12.2533 13.9533 11.7467 14.2657 11.4343Z"
                        fill="black" />
                    <path
                        d="M8.2657 11.4343L12.45 7.25C12.8642 6.83579 12.8642 6.16421 12.45 5.75C12.0358 5.33579 11.3642 5.33579 10.95 5.75L5.40712 11.2929C5.01659 11.6834 5.01659 12.3166 5.40712 12.7071L10.95 18.25C11.3642 18.6642 12.0358 18.6642 12.45 18.25C12.8642 17.8358 12.8642 17.1642 12.45 16.75L8.2657 12.5657C7.95328 12.2533 7.95328 11.7467 8.2657 11.4343Z"
                        fill="black" />
                </svg>
            </span>
            <!--end::Svg Icon-->
        </div>
        <!--end::Aside toggler-->
    </div>
    <!--end::Brand-->
    <!--begin::Aside menu-->
    <div class="aside-menu flex-column-fluid">
        <!--begin::Aside Menu-->
        <div class="hover-scroll-overlay-y my-5 my-lg-5" id="kt_aside_menu_wrapper" data-kt-scroll="true"
            data-kt-scroll-activate="{default: false, lg: true}" data-kt-scroll-height="auto"
            data-kt-scroll-dependencies="#kt_aside_logo, #kt_aside_footer" data-kt-scroll-wrappers="#kt_aside_menu"
            data-kt-scroll-offset="0">
            <!--begin::Menu-->
            <div class="menu menu-column menu-title-gray-800 menu-state-title-primary menu-state-icon-primary menu-state-bullet-primary menu-arrow-gray-500"
                id="#kt_aside_menu" data-kt-menu="true">
@php
    $dbMenus = \Illuminate\Support\Facades\Cache::remember('global_db_menus', 3600, function() {
        return \App\Models\MenuNavigation::with(['subMenuNavigation' => function($q) {
            $q->where('is_active', true)->orderBy('order');
        }])->where('is_active', true)->orderBy('order')->get();
    });

    $currentUser = auth()->user();
    $userRolesList = $currentUser && method_exists($currentUser, 'getRoleNamesLower') 
        ? $currentUser->getRoleNamesLower() 
        : ($currentUser && $currentUser->roles ? $currentUser->roles->pluck('name')->map(fn($r) => strtolower(trim($r)))->all() : []);
    $userRoles = collect($userRolesList);
    
    $isUrlActive = function($url) {
        $parsed = parse_url($url);
        $path = ltrim($parsed['path'] ?? '', '/');
        if (request()->is($path)) {
            // Exact match
        } elseif (($path === 'admin' || $path === '') && request()->is($path . '/*')) {
            // Prevent /admin from matching /admin/anything
            return false;
        } elseif (!request()->is($path . '/*')) {
            return false;
        }
        
        if (isset($parsed['query'])) {
            parse_str($parsed['query'], $queryArr);
            foreach ($queryArr as $key => $val) {
                if (request()->query($key) !== $val) {
                    return false;
                }
            }
        }
        return true;
    };
@endphp

@if($dbMenus->count() > 0)
    <div class="menu-item">
        <div class="menu-content pb-2">
            <span class="menu-section text-muted text-uppercase fs-8 ls-1">Menu Utama</span>
        </div>
    </div>
    @foreach($dbMenus as $menu)
        @php
            $permissions = array_filter(explode(',', $menu->permission ?? ''));
            $hasAccess = false;
            
            if ($menu->name === 'Dashboard') {
                $hasAccess = $currentUser && method_exists($currentUser, 'canAccessBiDashboard') && $currentUser->canAccessBiDashboard();
            } elseif ($menu->name === 'Menu Pengaturan' || $menu->name === 'Pengaturan') {
                $hasAccess = in_array('super admin', $userRolesList) || in_array('superadmin', $userRolesList);
            } elseif ($currentUser->isKoordinatorCahayaMart() && $menu->name === 'Akademik') {
                $hasAccess = false;
            } else {
                if (empty($permissions)) {
                    $hasAccess = true;
                } else {
                    foreach ($permissions as $perm) {
                        if ($currentUser->can(trim($perm))) {
                            $hasAccess = true;
                            break;
                        }
                    }
                }
            }

            $isOutletStaffOrKasir = method_exists(auth()->user(), 'isKasirOnly')
                ? auth()->user()->isKasirOnly()
                : (auth()->user()->isKasir() && !auth()->user()->isSuperAdmin());

            if ($isOutletStaffOrKasir) {
                if ($menu->name === 'Dashboard' || str_contains(strtolower($menu->name), 'entri data') || str_contains(strtolower($menu->name), 'entry data')) {
                    $hasAccess = false;
                }
            }
        @endphp
        
        @if($hasAccess)
            @if($menu->url)
                @php
                    $menuUrl = $menu->url;
                    if ($menuUrl && !str_starts_with($menuUrl, '/') && !str_starts_with($menuUrl, 'http') && !str_starts_with($menuUrl, '#')) {
                        $menuUrl = '/' . $menuUrl;
                    }
                    if ($menu->name === 'Dashboard' && method_exists(auth()->user(), 'isKasirOnly') && auth()->user()->isKasirOnly()) {
                        $mode = auth()->user()->isKasirKoperasi() ? 'kantin' : 'outlet';
                        $effectiveOutletId = auth()->user()->getEffectiveOutletId($mode);
                        $menuUrl = '/order-item?mode=' . $mode . ($effectiveOutletId ? '&outlet_id=' . $effectiveOutletId : '');
                    }
                @endphp
                <div class="menu-item">
                    <a class="menu-link {{ $isUrlActive($menuUrl) ? ' active' : '' }}"
                        href="{{ $menuUrl }}">
                        <span class="menu-icon">
                            <i class="{{ $menu->icon ?? 'fa-solid fa-circle' }}" style="color: #ffffff;"></i>
                        </span>
                        <span class="menu-title">{{ $menu->name }}</span>
                    </a>
                </div>
            @else
                @php
                    $accessibleSubmenus = $menu->subMenuNavigation->filter(function($sub) use ($currentUser, $userRolesList) {
                        if ($sub->url === route('menu-navigation.index') || str_contains($sub->url, 'menu-navigation')) {
                            return in_array('super admin', $userRolesList) || in_array('superadmin', $userRolesList) || $currentUser->can('Manage Menu Aplikasi');
                        }

                        if (str_contains($sub->url, 'report-audit')) {
                            return $currentUser && method_exists($currentUser, 'isSuperAdmin') && $currentUser->isSuperAdmin();
                        }

                        // Pindahkan UI PSB/PPDB ke Tab PSB pada Modul Akademik (hilangkan dari sidebar Master Data untuk semua role termasuk Super Admin)
                        $subPath = trim((string) parse_url((string) ($sub->url ?? ''), PHP_URL_PATH), '/');
                        $subNameLower = strtolower(trim((string) ($sub->name ?? '')));
                        if (
                            in_array($subPath, ['ppdb', 'psb'], true)
                            || str_contains($subNameLower, 'data ppdb')
                            || str_contains($subNameLower, 'manajemen psb')
                        ) {
                            return false;
                        }

                        if ($currentUser->isSuperAdmin()) {
                            return true;
                        }

                        if ($currentUser->isKoordinatorCahayaMart() || $currentUser->isKasirKoperasi()) {
                            if (str_contains($sub->url, '/karyawan') || str_contains(strtolower($sub->name), 'karyawan') || str_contains(strtolower($sub->name), 'payroll')) {
                                return false;
                            }
                            if (str_contains($sub->url, 'biometric') || str_contains(strtolower($sub->name), 'biometric') || str_contains(strtolower($sub->name), 'kiosk')) {
                                return false;
                            }
                        }

                        if ($currentUser->isKoordinatorCahayaMart()) {
                            $isKoperasiModule = str_contains($sub->url, '/item') || 
                                                str_contains($sub->url, '/order-item') || 
                                                str_contains($sub->url, '/pos-transaction') ||
                                                str_contains($sub->url, 'report-mart-cashflow');

                            if (!$isKoperasiModule && (str_contains($sub->url, 'mode=outlet') || str_contains($sub->url, 'mode=bisnis') || $sub->url === '/outlet')) {
                                return false;
                            }
                            if (str_contains($sub->url, 'report-profit-loss')) {
                                return false;
                            }
                            if (str_contains($sub->url, 'report-attendance') || str_contains(strtolower($sub->name), 'kehadiran siswa') || str_contains(strtolower($sub->name), 'presensi karyawan')) {
                                return false;
                            }
                            if (str_contains($sub->url, 'saving-history') || str_contains(strtolower($sub->name), 'tabungan santri')) {
                                return false;
                            }
                            if (str_contains($sub->url, 'audit/sync') || str_contains($sub->url, 'audit/diagnostics') || str_contains($sub->url, 'audit/duplicate-students')) {
                                return false;
                            }
                        }

                        if (str_contains($sub->url, 'pos-transaction')) {
                            if ($currentUser->isKasirOutlet() && (str_contains($sub->url, 'mode=kantin') || str_contains($sub->url, 'mode=bisnis'))) {
                                return false;
                            }
                            if ($currentUser->isKasirKoperasi() && (str_contains($sub->url, 'mode=outlet') || str_contains($sub->url, 'mode=bisnis'))) {
                                return false;
                            }
                        }

                        $subPerms = array_filter(explode(',', $sub->permission ?? ''));
                        if (empty($subPerms)) {
                            return true;
                        }
                        foreach ($subPerms as $perm) {
                            if (auth()->user()->can(trim($perm))) {
                                return true;
                            }
                        }
                        return false;
                    });
                    
                    $displayMenuName = $menu->name;
                    if (str_contains($menu->name, 'Pondok Mart')) {
                        if (auth()->user()->isKasirKoperasi() || auth()->user()->isKoordinatorCahayaMart()) {
                            $displayMenuName = 'Koperasi Pesantren';
                        } elseif (auth()->user()->isKasirOutlet()) {
                            $displayMenuName = 'Pondok Mart (Outlet)';
                        } else {
                            $displayMenuName = 'Pondok Mart & Koperasi';
                        }
                    }

                    $isOpen = false;
                    foreach ($accessibleSubmenus as $sub) {
                        $checkUrl = $sub->url;
                        if (auth()->user()->isKoordinatorCahayaMart() || auth()->user()->isKasirKoperasi()) {
                            if (str_contains($checkUrl, '/item')) $checkUrl = '/item?mode=kantin';
                        }
                        if ($isUrlActive($checkUrl)) {
                            $isOpen = true;
                            break;
                        }
                    }
                @endphp
                
                @if($accessibleSubmenus->count() > 0)
                    <div data-kt-menu-trigger="click" class="menu-item menu-accordion {{ $isOpen ? 'show' : '' }}">
                        <span class="menu-link">
                            <span class="menu-icon">
                                <i class="{{ $menu->icon ?? 'fa-solid fa-folder' }}" style="color: #ffffff;"></i>
                            </span>
                            <span class="menu-title">{{ $displayMenuName }}</span>
                            <span class="menu-arrow"></span>
                        </span>
                        <div class="menu-sub menu-sub-accordion menu-active-bg">
                            @foreach($accessibleSubmenus as $sub)
                                @php
                                    $subUrl = $sub->url;
                                    $subName = $sub->name;

                                    if (auth()->user()->isKoordinatorCahayaMart() || auth()->user()->isKasirKoperasi()) {
                                        if (str_contains($subUrl, '/item')) {
                                            $subUrl = '/item?mode=kantin';
                                        }
                                    }

                                    if (str_contains($subUrl, 'report-saldo') || str_contains(strtolower($subName), 'tabungan & saldo') || str_contains(strtolower($subName), 'tabungan dan saldo')) {
                                        $subName = 'Saldo Santri';
                                    }
                                    if (str_contains($subUrl, 'order-item')) {
                                        if (auth()->user()->isKasirKoperasi() || auth()->user()->isKoordinatorCahayaMart()) {
                                            $effectiveOutletId = auth()->user()->getEffectiveOutletId('kantin');
                                            $subUrl = '/order-item?mode=kantin' . ($effectiveOutletId ? '&outlet_id=' . $effectiveOutletId : '');
                                        } elseif (auth()->user()->isKasirOutlet() || auth()->user()->isKasir()) {
                                            $effectiveOutletId = auth()->user()->getEffectiveOutletId('outlet');
                                            $subUrl = '/order-item?mode=outlet' . ($effectiveOutletId ? '&outlet_id=' . $effectiveOutletId : '');
                                        }
                                    } elseif (str_contains($subName, 'Multi Outlet') || str_contains($subName, 'Multi-Outlet') || str_contains($subUrl, 'pos-transaction')) {
                                        if (str_contains($subUrl, 'mode=kantin') || auth()->user()->isKasirKoperasi() || auth()->user()->isKoordinatorCahayaMart()) {
                                            $subName = 'Laporan POS Kantin';
                                            $subUrl = '/pos-transaction?mode=kantin';
                                        } elseif (str_contains($subUrl, 'mode=outlet') || auth()->user()->isKasirOutlet()) {
                                            $subName = 'Laporan POS Outlet';
                                        } elseif (str_contains($subUrl, 'mode=bisnis')) {
                                            $subName = 'Laporan POS Bisnis';
                                        }
                                    }

                                    if ($subUrl && !str_starts_with($subUrl, '/') && !str_starts_with($subUrl, 'http') && !str_starts_with($subUrl, '#')) {
                                        $subUrl = '/' . $subUrl;
                                    }
                                @endphp
                                <div class="menu-item">
                                    <a class="menu-link {{ $isUrlActive($subUrl) ? ' active' : '' }}"
                                        href="{{ $subUrl }}">
                                        <span class="menu-bullet">
                                            <span class="bullet bullet-dot"></span>
                                        </span>
                                        <span class="menu-title">{{ $subName }}</span>
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endif
        @endif
    @endforeach
@endif
            </div>
            <!--end::Menu-->
        </div>
        <!--end::Aside Menu-->
    </div>
    <!--end::Aside menu-->
    <!--begin::Footer-->
    <div class="aside-footer flex-column-auto pt-5 pb-7 px-5" id="kt_aside_footer">
        <!--begin::Menu-->
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="btn btn-custom btn-primary w-100">
                <span class="btn-label">Logout</span>
                <!--begin::Svg Icon | path: icons/duotune/general/gen005.svg-->
                <span class="svg-icon btn-icon svg-icon-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none">
                        <path opacity="0.3"
                            d="M19 22H5C4.4 22 4 21.6 4 21V3C4 2.4 4.4 2 5 2H14L20 8V21C20 21.6 19.6 22 19 22ZM15 17C15 16.4 14.6 16 14 16H8C7.4 16 7 16.4 7 17C7 17.6 7.4 18 8 18H14C14.6 18 15 17.6 15 17ZM17 12C17 11.4 16.6 11 16 11H8C7.4 11 7 11.4 7 12C7 12.6 7.4 13 8 13H16C16.6 13 17 12.6 17 12ZM17 7C17 6.4 16.6 6 16 6H8C7.4 6 7 6.4 7 7C7 7.6 7.4 8 8 8H16C16.6 8 17 7.6 17 7Z"
                            fill="black" />
                        <path d="M15 8H20L14 2V7C14 7.6 14.4 8 15 8Z" fill="black" />
                    </svg>
                </span>
                <!--end::Svg Icon-->
            </button>
        </form>
    </div>
    <!--end::Footer-->
</div>