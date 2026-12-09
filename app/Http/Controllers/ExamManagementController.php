<?php

namespace App\Http\Controllers;

use App\Mail\UserAssignMail;
use App\Question;
use App\User;
use App\VerifyUser;
use Illuminate\Http\Request;
use App\Exam;
use App\Services\MailDelivery;
use Illuminate\Support\Facades\Http;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\Log;

class ExamManagementController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        // $this->middleware('permission:exams.view')->only(['index']);
        $this->middleware('permission:exams.create')->only(['create', 'store']);
        $this->middleware('permission:exams.edit')->only(['edit', 'update']);
        $this->middleware('permission:exams.delete')->only(['destroy']);
        $this->middleware('permission:exams.qr')->only(['downloadQr']);
        $this->middleware('permission:exams.answer_keys')->only(['editAnswerKeys', 'updateAnswerKeys']);
        $this->middleware('permission:exams.instructions')->only(['editInstruction', 'updateInstructions']);
        $this->middleware('permission:exam_results.view,exam_results.view_own')->only(['resultsIndex']);
        $this->middleware('permission:exam_results.detail')->only(['resultsShow']);
        $this->middleware('permission:exam_results.delete')->only(['destroyResultsIndex']);
        $this->middleware('permission:exam_results.export')->only(['exportExcel']);
        $this->middleware('permission:system.toggle_closed')->only(['toggleSiteClosed']);
    }

    // Menampilkan daftar semua ujian
    public function index()
    {
        $exams = Exam::latest()->paginate(10);
        return view('exams.index', compact('exams'));
    }

    // Menampilkan form tambah ujian
    public function create()
    {
        return view('exams.create');
    }

    // Menyimpan data ujian baru ke database
    public function store(Request $request)
    {
        $request->validate([
            'name'             => 'required|string|max:255',
            'type'             => 'required|in:mbti,disc,vak,epps,papi,big_five,pilgan,soal_kasus,uraian,angka,tes_kraeplin,cfit',
            'duration_minutes' => 'required|integer|min:1',
            'description'      => 'nullable|string',
            'question_file'    => 'required|mimes:pdf|max:10000',
        ]);

        $data = $request->all();

        $exam = Exam::create([
            'name'             => $request->name,
            'type'             => $request->type,
            'duration_minutes' => $request->duration_minutes,
            'description'      => $request->description,
        ]);
        
        ActivityLogger::logCreate($exam, $exam->id, $data, "Ujian baru di POST dengan judul: {$exam->name}, tipe: {$exam->type}, dan berdurasi: {$exam->duration_minutes} menit.");

        if ($request->hasFile('question_file')) {
            $file = $request->file('question_file');

            try {
                $response = \Illuminate\Support\Facades\Http::timeout(120)->attach(
                    'file',
                    file_get_contents($file),
                    $file->getClientOriginalName()
                )->post('http://127.0.0.1:8001/extract-pdf');

                // dd('Hasil Response: ', $response->json());


                if ($response->successful()) {
                    $result    = $response->json();
                    $pdfType   = $result['type'] ?? 'pilgan';
                    $questions = $result['data'] ?? [];

                    foreach ($questions as $index => $q) {
                        // Variabel default untuk gambar
                        $questionImage = $q['question_image'] ?? null;

                        if ($pdfType === 'disc') {
                            $boxNumber    = $q['box'] ?? ($index + 1);
                            $questionText = $boxNumber;
                            $options      = $q['options'] ?? [];
                            $number       = $boxNumber;
                        } 
                        // ==========================================
                        // LOGIKA KHUSUS CFIT (KONVERSI BASE64 KE JPG)
                        // ==========================================
                        elseif ($request->type === 'cfit' || $pdfType === 'cfit') {
                            $questionText = $q['question_text'] ?? 'Perhatikan pola gambar berikut dan pilih opsi yang tepat.';
                            $number       = $q['number'] ?? ($index + 1);
                            $options      = $q['options'] ?? [];
                            
                            // Jika Python mengirimkan gambar halaman dalam bentuk Base64
                            if (isset($q['image_base64'])) {
                                $imageName = 'cfit_' . time() . '_' . uniqid() . '.jpg';
                                $targetFolder = public_path('uploads/cfit');
                                
                                // Buat folder otomatis jika belum ada
                                if (!file_exists($targetFolder)) {
                                    mkdir($targetFolder, 0775, true);
                                }
                                
                                // Decode base64 dan simpan menjadi file gambar fisik (.jpg)
                                file_put_contents($targetFolder . '/' . $imageName, base64_decode($q['image_base64']));
                                
                                // Masukkan path gambar agar tersimpan di kolom 'question_image'
                                $questionImage = 'uploads/cfit/' . $imageName;
                            }
                        } 
                        else {
                            // Untuk angka, simpan seluruh struktur sebagai JSON
                            if ($pdfType === 'angka' && isset($q['table'])) {
                                $questionText = json_encode($q);
                            } else {
                                $questionText = $q['question'] ?? '';
                            }
                            
                            // Pengambilan nomor soal yang aman dari angka di dalam teks soal
                            $number = preg_match('/^(\d+)/', trim($q['question'] ?? ''), $matches) ? $matches[1] : ($index + 1);
                            $options      = $q['options'] ?? [];
                        }

                        // Simpan Soal ke Database
                        Question::create([
                            'exam_id'           => $exam->id,
                            'number'            => (int) $number,
                            'question_text'     => $questionText,
                            'options'           => $options,
                            'has_image_options' => $q['has_image_options'] ?? false,
                            'question_image'    => $questionImage, // Path cfit otomatis masuk ke sini
                        ]);
                    }

                    return redirect()->route('manage-exams.index')
                        ->with('success', "Ujian berhasil di POST dan " . count($questions) . " soal otomatis diimpor.");

                } else {
                    return redirect()->back()->with('error', 'Python gagal memproses PDF. Pastikan format PDF benar.');
                }

            } catch (\Exception $e) {
                // dd('Hasil Response: ', $e->getMessage());
                return redirect()->back()->with('error', 'Gagal terhubung ke Python Service: ' . $e->getMessage());
            }
        }

        return redirect()->route('manage-exams.index')->with('success', 'Ujian berhasil ditambahkan tanpa soal.');
    }

    public function edit(Request $request, $id)
    {
        $exam = Exam::findOrFail($id);
        $numbers = ['20', '40', '60', '80', '100'];
        $number_paginate = in_array($request->number, $numbers) ? $request->number : 20;

        if(auth()->user()->can('users.view')){
            $query = User::query();
        }else{
            $query = User::where('created_by', auth()->id());
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                ->orWhere('email', 'like', '%' . $search . '%');
            });
        }

        $users = $query->paginate($number_paginate);
        $users->appends($request->all());

        $assignedUserIds = $exam->users->pluck('id')->toArray();

        // Variabel 'number' yang tidak ada sudah dihapus dari compact()
        return view('admin.exams.peserta', compact('exam', 'users', 'assignedUserIds', 'number_paginate'));
    }

    public function update(Request $request, $id)
    {
    $exam = Exam::findOrFail($id);

    // 1. Ambil ID user yang sedang dicentang
    $selectedIds = array_values(array_unique(array_filter($request->input('user_ids', [])))); // ID yang dicheck

    // 2. Ambil ID user yang sedang ditampilkan di layar (dari hidden input tadi)
    $visibleIds  = array_values(array_unique(array_filter($request->input('visible_user_ids', []))));

    // 3. Cari user mana yang ditampilkan tapi TIDAK dicentang (berarti ingin dihapus)
    $idsToRemove = array_diff($visibleIds, $selectedIds);
    $currentAssignedIds = $exam->users()->pluck('users.id')->toArray();
    $newAssignedIds = array_values(array_diff($selectedIds, $currentAssignedIds));

    // 4. Proses Update Database
    // Tambahkan user yang dicentang (tanpa menghapus yang lama/yang tidak tampil)
    if (!empty($selectedIds)) {
        $exam->users()->syncWithoutDetaching($selectedIds);
    }

    $usersToNotify = User::whereIn('id', $newAssignedIds)
        ->whereDoesntHave('examSessions', function ($query) use ($exam) {
            $query->where('exam_id', $exam->id);
        })
        ->get();

    foreach ($usersToNotify as $user) {
        app(MailDelivery::class)->send($user->email, new UserAssignMail($user, $exam), [
            'event' => 'exam_assignment',
            'exam_id' => $exam->getKey(),
            'user_id' => $user->getKey(),
        ]);
    }

    // Hapus hanya user yang tampil di layar tapi tidak dicentang
    if (!empty($idsToRemove)) {
        $exam->users()->detach($idsToRemove);
    }

    // Update detail ujian lainnya
    $exam->update([
        'name' => $request->input('name', $exam->name),
        'type' => $request->input('type', $exam->type),
        'description' => $request->input('description', $exam->description),
        'duration_minutes' => $request->input('duration_minutes', $exam->duration_minutes),
    ]);


    ActivityLogger::logUpdate($exam, $exam->id, $exam, "Ujian dengan judul di UPDATE: {$exam->name}, tipe: {$exam->type}, dan berdurasi: {$exam->duration_minutes} menit.");
    
    $exam->refresh();

    // // Ambil semua nama user yang terdaftar di ujian ini
    // $userNames = $exam->users()->pluck('name')->implode(', ');


    return redirect()->back()->with('success', 'Data Ujian / Daftar peserta ' . ' berhasil diperbarui.');
    }

    public function resultsIndex()
    {
        // ========================================================
        // 1. RAZIA OTOMATIS: Tutup ujian yang ditinggalkan peserta
        // ========================================================
        $inProgressSessions = \App\ExamSession::with('exam')->where('status', 'in_progress')->get();

        foreach ($inProgressSessions as $session) {
            if ($session->exam) {
                // Hitung batas waktu ujian seharusnya (Waktu Mulai + Durasi)
                $endTime = \Carbon\Carbon::parse($session->start_time)->addMinutes($session->exam->duration_minutes);
                
                // Jika waktu sekarang sudah melewati batas akhir ujian
                if (\Carbon\Carbon::now()->greaterThanOrEqualTo($endTime)) {
                    // Paksa tutup sesi dan hitung nilainya
                    $session->update([
                        'status'   => 'completed', // atau 'timeout'
                        'end_time' => $endTime
                    ]);
                    
                    // Hitung nilai (Aman karena logika penilaian sudah kita buat kebal error)
                    $session->calculateAndSaveScore();
                }
            }
        }

        // ========================================================
        // 2. TAMPILKAN DATA SEPERTI BIASA
        // ========================================================
        // Ambil semua sesi yang sudah di-update
        $query = \App\ExamSession::with(['user', 'exam'])->latest();

        // Jika bukan admin dan tidak memiliki hak 'exam_results.view' (semua), tapi memiliki 'exam_results.view_own'
        if (!auth()->user()->hasRole('admin') && !auth()->user()->hasPermission('exam_results.view') && auth()->user()->hasPermission('exam_results.view_own')) {
            $query->whereHas('user', function ($q) {
                $q->where('created_by', auth()->id());
            });
        }

        $sessions = $query->paginate(10);

        return view('admin.exams.results_index', compact('sessions'));
    }

    public function destroyResultsIndex($id)
    {
        // Ambil semua sesi yang sudah selesai atau sedang berlangsung
        $sessions = \App\ExamSession::with(['user'])->findOrFail($id);

        if (!auth()->user()->hasRole('admin') && !auth()->user()->hasPermission('exam_results.view') && auth()->user()->hasPermission('exam_results.view_own')) {
            if ($sessions->user && $sessions->user->created_by !== auth()->id()) {
                abort(403, 'Anda hanya dapat menghapus hasil ujian dari peserta yang Anda buat sendiri.');
            }
        }

        $sessions->delete();

        ActivityLogger::logUpdate($sessions, $sessions->id, $sessions, "Hasil Ujian {$sessions->user->name} untuk posisi {$sessions->user->position}, di DELETE");


        return redirect()->route('manage-exams.results')->with('success', 'Hasil ujian berhasil dihapus.');
    }

    public function resultsShow($session_id)
    {
        $session = \App\ExamSession::with(['user', 'exam.questions', 'proctoringLogs', 'userAnswers'])
                    ->findOrFail($session_id);

        if (!auth()->user()->hasRole('admin') && !auth()->user()->hasPermission('exam_results.view') && auth()->user()->hasPermission('exam_results.view_own')) {
            if ($session->user && $session->user->created_by !== auth()->id()) {
                abort(403, 'Anda hanya dapat melihat hasil ujian dari peserta yang Anda buat sendiri.');
            }
        }

        $verifyUser = VerifyUser::where('email', $session->user->email)->first();

        // Di sini nanti kamu bisa tambahkan logika hitung skor DISC/MBTI
        // berdasarkan data dari $session->answers

        return view('admin.exams.results_show', compact('session', 'verifyUser'));
    }

    // Menghasilkan dan mengembalikan QR code PNG berisi link publik ujian
    public function downloadQr($id)
    {
        $exam = Exam::findOrFail($id);

        // Gunakan link publik untuk peserta (route model binding by token)
        $publicLink = route('exam.show', $exam);

        // Gunakan QuickChart API untuk membuat QR sederhana tanpa dependensi tambahan
        $qrUrl = 'https://quickchart.io/qr?text=' . urlencode($publicLink) . '&size=400';

        try {
            $response = Http::get($qrUrl);
            if ($response->successful()) {
                $contents = $response->body();
                $filename = 'exam_qr_' . $exam->id . '.png';

                return response($contents, 200)
                    ->header('Content-Type', 'image/png')
                    ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
            }
        } catch (\Exception $e) {
            // Jika gagal, redirect kembali dengan pesan error
            return redirect()->back()->with('error', 'Gagal membuat QR: ' . $e->getMessage());
        }

        return redirect()->back()->with('error', 'Gagal membuat QR untuk ujian ini.');
    }

    public function destroy($id){
        $exam = Exam::findOrFail($id);
        $exam->delete();

        ActivityLogger::logDelete($exam, $exam->id, $exam, "Ujian dengan judul: {$exam->name}, di DELETE.");
    
        return redirect()->route('manage-exams.index')->with('success', 'Ujian berhasil dihapus.');
    }

    // ========================================================
    // FUNGSI EXPORT HASIL KE EXCEL (CSV FORMAT)
    // ========================================================
    // public function exportExcel($session_id)
    // {
    //     $session = \App\ExamSession::with(['user', 'exam.questions', 'userAnswers'])
    //                 ->findOrFail($session_id);
                    
    //     // Mengambil data murni dari hasil Verifikasi User
    //     $verifyUser = \App\VerifyUser::where('email', $session->user->email)->first();

    //     // Variabel untuk menampung data Verify User (Fallback jika kosong)
    //     $vName  = $verifyUser ? $verifyUser->name : $session->user->name;
    //     $vEmail = $verifyUser ? $verifyUser->email : $session->user->email;
    //     $vPhone = $verifyUser ? $verifyUser->phone : ($session->user->phone ?? '-');
    //     $vPos   = $verifyUser ? $verifyUser->position : ($session->user->position ?? '-');

    //     // Format Nama File (Contoh: Hasil_Ujian_Albert_20260605.csv)
    //     $fileName = 'Hasil_Ujian_' . preg_replace('/[^A-Za-z0-9]/', '_', $vName) . '_' . date('Ymd') . '.csv';

    //     $headers = [
    //         "Content-type"        => "text/csv",
    //         "Content-Disposition" => "attachment; filename=$fileName",
    //         "Pragma"              => "no-cache",
    //         "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
    //         "Expires"             => "0"
    //     ];

    //     $callback = function() use($session, $vName, $vEmail, $vPhone, $vPos) {
    //         $file = fopen('php://output', 'w');
            
    //         // Tambahkan BOM agar Microsoft Excel mendeteksi teks ini sebagai UTF-8 secara otomatis
    //         fputs($file, $bom =( chr(0xEF) . chr(0xBB) . chr(0xBF) ));

    //         // --- 1. TULIS HEADER DATA PESERTA ---
    //         fputcsv($file, ['=======================================']);
    //         fputcsv($file, ['INFO PESERTA (DARI DATA VERIFIKASI)']);
    //         fputcsv($file, ['=======================================']);
    //         fputcsv($file, ['Nama', $vName]);
    //         fputcsv($file, ['Email', $vEmail]);
    //         fputcsv($file, ['Telepon', $vPhone]);
    //         fputcsv($file, ['Posisi Dilamar', $vPos]);
    //         fputcsv($file, ['']); // Baris kosong pembatas
            
    //         // --- 2. TULIS HEADER DATA UJIAN ---
    //         fputcsv($file, ['=======================================']);
    //         fputcsv($file, ['INFO UJIAN']);
    //         fputcsv($file, ['=======================================']);
    //         fputcsv($file, ['Nama Ujian', $session->exam->name]);
    //         fputcsv($file, ['Tipe Ujian', strtoupper($session->exam->type)]);
    //         fputcsv($file, ['Status', strtoupper($session->status)]);
    //         fputcsv($file, ['Waktu Selesai', $session->end_time ?? '-']);
    //         fputcsv($file, ['']); // Baris kosong pembatas

    //         // --- 3. TULIS DETAIL JAWABAN PESERTA ---
    //         fputcsv($file, ['=======================================']);
    //         fputcsv($file, ['DETAIL JAWABAN SOAL']);
    //         fputcsv($file, ['=======================================']);
    //         fputcsv($file, ['No', 'Pertanyaan / Pernyataan', 'Jawaban Peserta']); // Header Tabel

    //         foreach ($session->exam->questions as $question) {
    //             $userAnswer = $session->userAnswers->where('question_number', $question->number)->first();
    //             $data = $userAnswer ? $userAnswer->answers : null;
    //             $answerString = '❌ Kosong / Tidak Terisi';

    //             if ($data) {
    //                 if ($session->exam->type == 'disc') {
    //                     $most = $data['most'] ?? '-';
    //                     $least = $data['least'] ?? '-';
    //                     $answerString = "Most: $most | Least: $least";
    //                 } elseif ($session->exam->type == 'angka' || $session->exam->type == 'uraian') {
    //                     // Jika memiliki struktur tabel kotak-kotak detail
    //                     if (isset($data['details']) && !empty($data['details'])) {
    //                         $ansArr = [];
    //                         foreach ($data['details'] as $lbl => $val) {
    //                             // Titik format angka
    //                             $valFormat = is_numeric($val) ? number_format($val, 0, ',', '.') : $val;
    //                             $ansArr[] = "$lbl : $valFormat";
    //                         }
    //                         $answerString = implode(" \n ", $ansArr); // Pisahkan dengan Enter di Excel
    //                     } else {
    //                         $answerString = $data['answer_text'] ?? '-';
    //                     }
    //                 } elseif ($session->exam->type == 'soal_kasus') {
    //                     $uploadedFiles = json_decode($session->answer_file, true) ?: [];
    //                     if(!empty($uploadedFiles)){
    //                         $names = array_column($uploadedFiles, 'name');
    //                         $answerString = "File Diupload: " . implode(", ", $names);
    //                     } else {
    //                         $answerString = "❌ Tidak mengunggah file.";
    //                     }
    //                 } else {
    //                     // Untuk PG Akuntansi, MBTI, VAK
    //                     $answerString = $data['selected'] ?? '-';
    //                 }
    //             }

    //             // Hapus kode HTML/JSON panjang dari soal agar Excel tidak rusak
    //             $qText = $session->exam->type == 'angka' ? 'Soal Penjumlahan Tabel Angka' : strip_tags($question->question_text);
                
    //             fputcsv($file, [$question->number, $qText, $answerString]);
    //         }

    //         fclose($file);
    //     };

    //     return response()->stream($callback, 200, $headers);
    // }

    // ========================================================
    // FUNGSI EXPORT HASIL KE EXCEL (VERSI RAPIH & STYLING)
    // ========================================================
    public function exportExcel($session_id)
    {
        $session = \App\ExamSession::with(['user', 'exam.questions', 'userAnswers'])
                    ->findOrFail($session_id);

        if (!auth()->user()->hasRole('admin') && !auth()->user()->hasPermission('exam_results.view') && auth()->user()->hasPermission('exam_results.view_own')) {
            if ($session->user && $session->user->created_by !== auth()->id()) {
                abort(403, 'Anda hanya dapat mengunduh hasil ujian dari peserta yang Anda buat sendiri.');
            }
        }
                    
        $verifyUser = \App\VerifyUser::where('email', $session->user->email)->first();

        $vName  = $verifyUser ? $verifyUser->name : $session->user->name;
        // Convert HTML report to XLSX so answer images can be embedded in the workbook.
        $fileName = 'Hasil_Ujian_' . preg_replace('/[^A-Za-z0-9]/', '_', $vName) . '_' . date('Ymd') . '.xlsx';
        $temporaryImagePaths = [];
        $xlsxPath = tempnam(sys_get_temp_dir(), 'exam-results-');

        if ($xlsxPath === false) {
            throw new \RuntimeException('Gagal menyiapkan file Excel untuk hasil ujian.');
        }

        try {
            $imageAnswerFiles = [];
            foreach ($session->exam->questions as $question) {
                $userAnswer = $session->userAnswers->where('question_number', $question->number)->first();
                $answerText = $userAnswer ? ($userAnswer->answers['answer_text'] ?? null) : null;

                if (!is_string($answerText) || strpos($answerText, 'data:image/') !== 0) {
                    continue;
                }

                if (!preg_match('/^data:image\/(png|jpe?g|gif);base64,([A-Za-z0-9+\/=]+)$/', $answerText, $matches)) {
                    throw new \RuntimeException('Format gambar pada jawaban soal ' . $question->number . ' tidak valid.');
                }

                $imageData = base64_decode($matches[2], true);
                $imageInfo = $imageData === false ? false : @getimagesizefromstring($imageData);
                $expectedMimeType = $matches[1] === 'jpg' ? 'image/jpeg' : 'image/' . $matches[1];

                if (
                    $imageData === false ||
                    strlen($imageData) > 10485760 ||
                    !$imageInfo ||
                    $imageInfo['mime'] !== $expectedMimeType
                ) {
                    throw new \RuntimeException('Gambar pada jawaban soal ' . $question->number . ' tidak dapat diproses atau melebihi 10 MB.');
                }

                $imagePath = tempnam(sys_get_temp_dir(), 'exam-answer-');
                if ($imagePath === false) {
                    throw new \RuntimeException('Gagal menyiapkan gambar jawaban untuk diekspor.');
                }
                $temporaryImagePaths[] = $imagePath;

                if (file_put_contents($imagePath, $imageData) === false) {
                    throw new \RuntimeException('Gagal menulis gambar jawaban sementara untuk diekspor.');
                }

                $imageAnswerFiles[$question->number] = $imagePath;
            }

            $html = view('admin.exams.export_excel', compact('session', 'verifyUser', 'imageAnswerFiles'))->render();
            $spreadsheet = (new \PhpOffice\PhpSpreadsheet\Reader\Html())->loadFromString($html);
            foreach (['A', 'B', 'C', 'D', 'E'] as $column) {
                $spreadsheet->getActiveSheet()->getColumnDimension($column)->setAutoSize(true);
            }
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($xlsxPath);
        } catch (\Throwable $exception) {
            if (is_file($xlsxPath)) {
                unlink($xlsxPath);
            }

            throw $exception;
        } finally {
            foreach ($temporaryImagePaths as $imagePath) {
                if (is_file($imagePath)) {
                    unlink($imagePath);
                }
            }
        }

        return response()->download($xlsxPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    // ========================================================
    // FUNGSI UNTUK MENGELOLA KUNCI JAWABAN
    // ========================================================
    
    /**
     * Menampilkan form untuk mengedit kunci jawaban
     */
    public function editAnswerKeys($id)
    {
        $exam = Exam::with('questions')->findOrFail($id);
        
        // Filter hanya soal yang bisa memiliki kunci jawaban
        $editableQuestions = $exam->questions->filter(function($q) {
            // Logika filter kamu (dikembalikan true semua untuk saat ini)
            return true;
        });

        // Looping (Transform) setiap soal untuk mengekstrak teksnya
        $editableQuestions->transform(function ($q) {
            // Coba terjemahkan teksnya dari JSON
            $parsedData = json_decode($q->question_text, true);
            
            // Cek apakah datanya benar-benar JSON array dan punya kunci 'question' (Misal: Soal Angka)
            if (is_array($parsedData) && isset($parsedData['question'])) {
                // Jika ya, ambil teks pertanyaannya dari dalam JSON
                $q->kalimat_soal = $parsedData['question'];
            } else {
                // Jika bukan JSON (soal PG biasa / uraian), langsung gunakan teks aslinya
                $q->kalimat_soal = $q->question_text;
            }

            return $q;
        });

        // Tidak perlu mengirim $kalimatSoal secara terpisah, karena sudah disuntikkan ke dalam $editableQuestions
        return view('admin.exams.edit_answer_keys', compact('exam', 'editableQuestions'));
    }
    /**
     * Menyimpan kunci jawaban
     */
    public function updateAnswerKeys(Request $request, $id)
    {
        // 1. Validasi Input
        $request->validate([
            'answer_keys'               => 'required|array',
            'answer_keys.*.question_id' => 'required|exists:questions,id',
            'answer_keys.*.is_table'    => 'required|boolean',
            'answer_keys.*.details'     => 'required_if:answer_keys.*.is_table,true|array',
            'answer_keys.*.key'         => 'required_if:answer_keys.*.is_table,false|string',
        ]);

        // 2. Ambil Data Ujian
        $exam = Exam::findOrFail($id);

        // 3. Proses Update Kunci Jawaban
        foreach ($request->answer_keys as $answerData) {
            // Tentukan format penyimpanan berdasarkan tipe soal
            $answerKeyValue = $answerData['is_table'] 
                ? json_encode($answerData['details']) 
                : ($answerData['key'] ?? null);

            // Update data pertanyaan terkait
            $question = Question::where('exam_id', $exam->id)
                ->where('id', $answerData['question_id'])
                ->firstOrFail();

            $question->update([
                'answer_key' => $answerKeyValue
            ]);

            // 4. Catat Log Aktivitas
            ActivityLogger::logUpdate($question, $question, $request->all(), "Kunci Jawaban untuk ujian: {$exam->name}, telah di UPDATE");
        }

        // 5. Kembali ke Halaman Sebelumnya
        return redirect()->back()->with('success', 'Kunci jawaban berhasil diperbarui');
    }

    /**
     * Menampilkan daftar hasil ujian dengan score
     */
    public function resultsIndexWithScore()
    {
        // ========================================================
        // 1. RAZIA OTOMATIS: Tutup ujian yang ditinggalkan peserta
        // ========================================================
        $inProgressSessions = \App\ExamSession::with('exam')->where('status', 'in_progress')->get();

        foreach ($inProgressSessions as $session) {
            if ($session->exam) {
                // Hitung batas waktu ujian seharusnya (Waktu Mulai + Durasi)
                $endTime = \Carbon\Carbon::parse($session->start_time)->addMinutes($session->exam->duration_minutes);
                
                // Jika waktu sekarang sudah melewati batas akhir ujian
                if (\Carbon\Carbon::now()->greaterThanOrEqualTo($endTime)) {
                    // Paksa tutup sesi dan hitung nilainya
                    $session->update([
                        'status'   => 'completed', // atau 'timeout'
                        'end_time' => $endTime
                    ]);
                    
                    // Hitung nilai (Aman karena logika penilaian sudah kita buat kebal error)
                    $session->calculateAndSaveScore();
                }
            }
        }

        $sessions = \App\ExamSession::with(['user', 'exam'])
                    ->whereNotNull('score')
                    ->latest()
                    ->paginate(10);

        return view('admin.exams.results_index_with_score', compact('sessions'));
    }

    public function toggleSiteClosed()
    {
        // Ambil status saat ini
        $isClosed = \Illuminate\Support\Facades\Cache::get('site_closed_mode', false);

        if ($isClosed) {
            // Jika sedang tutup, maka BUKA
            \Illuminate\Support\Facades\Cache::put('site_closed_mode', false);
            return redirect()->back()->with('success', 'Website sekarang NORMAL (Bisa diakses publik).');
        } else {
            // Jika sedang buka, maka TUTUP
            \Illuminate\Support\Facades\Cache::put('site_closed_mode', true);
            return redirect()->back()->with('error', 'Website sekarang CLOSED (Terkunci untuk publik).');
        }
    }

    public function updateInstructions(Request $request, $id)
    {
        $exam = Exam::findOrFail($id);
        
        $instructions = [];
        if ($request->has('instruction_items')) {
            foreach ($request->instruction_items as $item) {
                // Jika ada file gambar
                if (isset($item['file'])){
                    $destinationPath = 'instruction-exam';
                    $file = $item['file'];
                    if (!file_exists($destinationPath)) {
                        mkdir($destinationPath, 0755, true);
                    }
                    $filename = 'instruction' . $item['number'] . '_' . time() . '.' . $file->getClientOriginalExtension();
                    $file->move(public_path($destinationPath), $filename);
                    $instructions[$item['number']] = ['type' => 'image', 'content' => asset($destinationPath . '/' . $filename)];
                } else {
                    // Jika hanya teks
                    $instructions[$item['number']] = ['type' => 'text', 'content' => $item['text']];
                }
            }
        }
        
        $exam->update(['instructions' => json_encode($instructions)]);
        return redirect()->back()->with('success', 'Instruksi berhasil disimpan');
    }

    public function editInstruction(Exam $exam){
        
        return view('admin.exams.edit_instructions', compact('exam'));
    }
}