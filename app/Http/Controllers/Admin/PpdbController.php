<?php

namespace App\Http\Controllers\Admin;

use App\Models\AcademicYear;
use App\Models\Ppdb;
use App\Models\School;
use App\Models\PpdbType;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\PpdbRegistration;
use Yajra\DataTables\DataTables;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\Admin\PpdbRequest;

class PpdbController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if (!Auth::user()->can('Manage PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }

        return redirect()->route('academic.index', ['tab' => 'psb']);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        if (!Auth::user()->can('Create PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        return view('admins.ppdb.create-edit', [
            'ppdbTypes' => PpdbType::where('is_active', true)->get(),
            'schools' => School::hasSchool()->orderBy('name', 'asc')->get()
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(PpdbRequest $request)
    {
        if (!Auth::user()->can('Create PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image'] = 'storage/' . $request->file('image')->store('images/ppdb', 'public');
        }
        $data['slug'] = Str::slug($data['name']);
        Ppdb::create($data);
        return redirect()->route('ppdb.index')->with('success', 'Data berhasil ditambahkan');
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $id)
    {
        if (!Auth::user()->can('Manage PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }

        $ppdb = Ppdb::find($id);
        if ($ppdb && $ppdb->school_id) {
            return redirect()->route('academic.index', ['tab' => 'psb', 'school_id' => $ppdb->school_id]);
        }

        return redirect()->route('academic.index', ['tab' => 'psb']);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Ppdb $ppdb)
    {
        if (!Auth::user()->can('Edit PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        return view('admins.ppdb.create-edit', [
            'ppdb' => $ppdb,
            'ppdbTypes' => PpdbType::where('is_active', true)->get(),
            'schools' =>  School::hasSchool()->orderBy('name', 'asc')->get()
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(PpdbRequest $request, Ppdb $ppdb)
    {
        if (!Auth::user()->can('Edit PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image'] = 'storage/' . $request->file('image')->store('images/ppdb', 'public');
        }
        $ppdb->update($data);
        return redirect()->route('ppdb.index')->with('success', 'Data berhasil diubah');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Ppdb $ppdb)
    {
        if (!Auth::user()->can('Delete PPDB')) {
            return redirect()->back()->with('error', 'Maaf, Anda tidak memiliki akses untuk halaman tersebut');
        }
        file_exists($ppdb->image) ? unlink($ppdb->image) : null;
        $ppdb->delete();
        return redirect()->route('ppdb.index')->with('success', 'Data berhasil dihapus');
    }
}
