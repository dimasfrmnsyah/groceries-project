<?php

namespace App\Http\Controllers;

use App\Models\tb_units;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Yajra\DataTables\Facades\DataTables;
class TbUnitsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $types = tb_units::all();
        if($request->ajax()) {
            return DataTables::of($types)
                    ->addColumn('action', function ($type) {
                        return '<a href="'.e(route('master-unit.edit', $type->id)).'" class="btn btn-sm btn-success"><i class="bx bx-pencil me-0"></i></a> '
                            .'<a href="'.e(route('master-unit.confirm-delete', $type->id)).'" class="btn btn-sm btn-danger" aria-label="Hapus satuan"><i class="bx bx-trash me-0"></i> Hapus</a>';
                    })
                    ->rawColumns(['action'])
                    ->make(true);
        }
        return view('pages.admin.master.manage_unit.index');
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('pages.admin.master.manage_unit.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'unit_name' => 'required',
            'description' => 'nullable'
        ]);

        DB::beginTransaction();
        try {
            tb_units::create($validated);
            DB::commit();
            return redirect('/master-unit')->with('success', 'Data berhasil dikirim!');
        } catch(\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage());
        }
    }
    /**
     * Display the specified resource.
     */
    public function show(tb_units $tb_units)
    {
        //
    }

  
    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $unit = tb_units::where('id', $id)->first();
        return view('pages.admin.master.manage_unit.create', ['unit'=>$unit]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'unit_name' => 'required',
            'description' => 'nullable',
        ]);

        DB::beginTransaction();
        try {
            tb_units::where('id', $id)->update($data);
            DB::commit();
            return redirect('/master-unit')->with('success', 'Data berhasil diperbaharui!');
        } catch(\Exception $e) {
            DB::rollBack();
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function confirmDestroy($id)
    {
        $unit = tb_units::findOrFail($id);
        return view('pages.admin.master.manage_unit.delete', compact('unit'));
    }

    public function destroy(Request $request, $id)
    {
        $item = tb_units::find($id);
        if (!$item) {
            if (!$request->expectsJson()) {
                return redirect()->route('master-unit.index')->with('error', 'Satuan tidak ditemukan atau sudah dihapus.');
            }
            return response()->json([
                'success' => false,
                'message' => 'Satuan tidak ditemukan atau sudah dihapus.',
            ], 404);
        }

        try {
            DB::transaction(function () use ($item) {
                $item->delete();
            });
            if (!$request->expectsJson()) {
                return redirect()->route('master-unit.index')->with('success', 'Satuan berhasil dihapus.');
            }
            return response()->json([
                'success' => true,
                'message' => 'Satuan berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            report($e);
            if (!$request->expectsJson()) {
                return redirect()->route('master-unit.index')->with('error', 'Satuan gagal dihapus. Silakan coba lagi atau hubungi admin.');
            }
            return response()->json([
                'success' => false,
                'message' => 'Satuan gagal dihapus. Silakan coba lagi atau hubungi admin.',
            ], 500);
        }
    }
}
