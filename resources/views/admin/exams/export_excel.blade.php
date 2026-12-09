<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body>
    {{-- Atribut border="1" akan otomatis menjadi garis (border) tabel di Excel --}}
    <table border="1" style="border-collapse: collapse; font-family: Arial, sans-serif;">
        <thead>
            <tr>
                {{-- Judul Besar --}}
                <th colspan="4" style="background-color: #4e73df; color: #ffffff; font-size: 16px; font-weight: bold; text-align: center; height: 40px; vertical-align: middle;">
                    LAPORAN HASIL UJIAN PSIKOTES
                </th>
            </tr>
        </thead>
        <tbody>
            <tr><td colspan="4"></td></tr>

            {{-- ===================================== --}}
            {{-- DATA PESERTA DARI HRD --}}
            {{-- ===================================== --}}
            <tr>
                <td colspan="4" style="background-color: #4e73df; font-weight: bold; text-align: center;">INFO PESERTA (DIISI HRD)</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Nama</td>
                <td colspan="3">{{ $session->user->name }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Email</td>
                <td colspan="3">{{ $session->user->email }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Telepon</td>
                {{-- mso-number-format:'\@' mencegah Excel menghilangkan angka 0 di depan nomor telepon --}}
                <td colspan="3" style="mso-number-format:'\@';">{{ $session->user->phone ?? '-' }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Posisi Dilamar</td>
                <td colspan="3">{{ $session->user->position ?? '-' }}</td>
            </tr>

            <tr><td colspan="4"></td></tr>

            {{-- ===================================== --}}
            {{-- DATA VERIFIKASI PESERTA --}}
            {{-- ===================================== --}}
            <tr>
                <td colspan="4" style="background-color: #4e73df; font-weight: bold; text-align: center;">INFO VERIFIKASI PESERTA (DIISI USER)</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Nama</td>
                <td colspan="3">{{ $verifyUser->name ?? $session->user->name }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Email</td>
                <td colspan="3">{{ $verifyUser->email ?? $session->user->email }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Telepon</td>
                <td colspan="3" style="mso-number-format:'\@';">{{ $verifyUser->phone ?? $session->user->phone ?? '-' }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Posisi Dilamar</td>
                <td colspan="3">{{ $verifyUser->position ?? $session->user->position ?? '-' }}</td>
            </tr>

            <tr><td colspan="4"></td></tr>

            {{-- ===================================== --}}
            {{-- DATA UJIAN --}}
            {{-- ===================================== --}}
            <tr>
                <td colspan="4" style="background-color: #4e73df; font-weight: bold; text-align: center;">INFO UJIAN</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Nama Ujian</td>
                <td colspan="3">{{ $session->exam->name }}</td>
            </tr>
            <!-- <tr>
                <td style="font-weight: bold;">Tipe Ujian</td>
                <td colspan="3">{{ strtoupper($session->exam->type) }}</td>
            </tr> -->
            <tr>
                <td style="font-weight: bold;">Status</td>
                <td colspan="3">{{ strtoupper($session->status) }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Waktu Mulai</td>
                <td colspan="3">{{ $session->created_at ?? '-' }}</td>
            </tr>
            <tr>
                <td style="font-weight: bold;">Waktu Selesai</td>
                <td colspan="3">{{ $session->end_time ?? '-' }}</td>
            </tr>
            <tr>
                @php
                    $score = $session->score;

                    if ($score >= 70) {
                        $scoreColor = 'background-color: #26fe60;';
                    } elseif ($score >= 60) {
                        $scoreColor = 'background-color: #faf026;'; 
                    } else {
                        $scoreColor = 'background-color: #f62b2b;'; 
                    }
                @endphp
                <td style="font-weight: bold; {{ $scoreColor }}">Nilai Akhir</td>
                <td colspan="3" style="{{ $scoreColor }}">{{ $session->score !== null ? number_format($session->score, 2) . ' / 100' : 'Belum tersedia' }}</td>
            </tr>

            <tr><td colspan="4"></td></tr>

            {{-- ===================================== --}}
            {{-- DETAIL JAWABAN --}}
            {{-- ===================================== --}}
            <tr>
                <th style="background-color: #1cc88a; color: white; font-weight: bold; text-align: center;">No</th>
                <th style="background-color: #1cc88a; color: white; font-weight: bold; text-align: center;">Pertanyaan / Pernyataan</th>
                <th style="background-color: #1cc88a; color: white; font-weight: bold; text-align: center;">Jawaban Peserta</th>
                <th style="background-color: #1cc88a; color: white; font-weight: bold; text-align: center;">Kunci Jawaban</th>
            </tr>

            @foreach($session->exam->questions as $question)
                @php
                    $userAnswer = $session->userAnswers->where('question_number', $question->number)->first();
                    $data = $userAnswer ? $userAnswer->answers : null;
                    $answerString = '❌ Kosong / Tidak Terisi';

                    if (isset($imageAnswerFiles[$question->number])) {
                        $imagePath = e($imageAnswerFiles[$question->number]);
                        $answerString = '<img src="' . $imagePath . '" alt="Gambar jawaban" width="240" height="120" />';
                    } elseif ($data) {
                        if ($session->exam->type == 'disc') {
                            $most = $data['most'] ?? '-';
                            $least = $data['least'] ?? '-';
                            // br khusus excel agar pindah baris tapi tetap di kotak yang sama
                            $answerString = "Most: $most <br style='mso-data-placement:same-cell;' /> Least: $least";
                        } elseif ($session->exam->type == 'angka' || $session->exam->type == 'uraian' || $session->exam->type == 'tes_kraeplin') {
                            if (isset($data['details']) && !empty($data['details'])) {
                                $ansArr = [];
                                foreach ($data['details'] as $lbl => $val) {
                                
                                    $cleanVal = str_replace('.', '', $val);

                                    $valFormat = is_numeric($cleanVal) ? number_format($cleanVal, 0, ',', '.') : $val;
                                    $ansArr[] = "$lbl : $valFormat";
                                }
                                $answerString = implode("<br style='mso-data-placement:same-cell;' />", $ansArr);
                            } else {
                                $answerString = $data['answer_text'] ?? '-';
                            }
                        } elseif ($session->exam->type == 'soal_kasus') {
                            $uploadedFiles = json_decode($session->answer_file, true) ?: [];

                            if (!empty($uploadedFiles)) {
                                $fileLinks = [];
                                foreach ($uploadedFiles as $uploadedFile) {
                                    $fileName = $uploadedFile['name'] ?? basename($uploadedFile['path'] ?? '');
                                    if (!empty($uploadedFile['path'])) {
                                        $fileUrl = e(url($uploadedFile['path']));
                                        $fileLinks[] = '<a href="' . $fileUrl . '">' . e($fileName) . '</a>';
                                    } else {
                                        $fileLinks[] = e($fileName);
                                    }
                                }
                                $answerString = 'File Diupload: ' . implode('<br />', $fileLinks);
                            } else {
                                $tableData = $data ?: [];
                                $filteredTableData = [];
                                if (is_array($tableData)) {
                                    foreach ($tableData as $row) {
                                        $isEmpty = true;
                                        if (is_array($row)) {
                                            foreach ($row as $cell) {
                                                if ($cell !== null && $cell !== '') {
                                                    $isEmpty = false;
                                                    break;
                                                }
                                            }
                                        }
                                        if (!$isEmpty) {
                                            $filteredTableData[] = $row;
                                        }
                                    }
                                }

                                if (!empty($filteredTableData)) {
                                    $rowsHtml = '';
                                    foreach ($filteredTableData as $row) {
                                        $rowsHtml .= '<tr>'
                                            . '<td style="vertical-align:top;">' . date('d-m-Y', strtotime($row[0]) ?? '') . '</td>'
                                            . '<td style="vertical-align:top;">' . ($row[1] ?? '') . '</td>'
                                            . '<td style="vertical-align:top;">' . ($row[2] ?? '') . '</td>'
                                            . '<td style="vertical-align:top; text-align:right;">' . ($row[3] ?? '') . '</td>'
                                            . '<td style="vertical-align:top; text-align:right;">' . ($row[4] ?? '') . '</td>'
                                            . '</tr>';
                                    }

                                    $answerString = '<table border="1" cellpadding="3" cellspacing="0" '
                                        . 'style="border-collapse:collapse; width:100%; vertical-align:top;">'
                                        . '<tr style="font-weight:bold;background-color:#f2f2f2;">'
                                        . '<td>Tanggal</td><td>Keterangan</td><td>Ref</td><td>Debit</td><td>Kredit</td>'
                                        . '</tr>'
                                        . $rowsHtml
                                        . '</table>';
                                } else {
                                    $answerString = '❌ Tidak mengunggah file & tabel jurnal kosong.';
                                }
                            }
                        } else {
                            $answerString = $data['selected'] ?? '-';
                        }
                    }

                    $answerKey = trim((string) $question->answer_key);
                    $answerKeyString = 'Tidak Ada Kunci Jawaban Pasti';

                    if ($answerKey !== '') {
                        $decodedAnswerKey = json_decode($answerKey, true);

                        if (is_array($decodedAnswerKey)) {
                            $answerKeyLines = [];
                            foreach ($decodedAnswerKey as $label => $expectedValue) {
                                $value = is_scalar($expectedValue) || $expectedValue === null
                                    ? (string) $expectedValue
                                    : json_encode($expectedValue, JSON_UNESCAPED_UNICODE);
                                $answerKeyLines[] = (is_int($label) ? '' : $label . ': ') . $value;
                            }

                            if (!empty($answerKeyLines)) {
                                $answerKeyString = implode("\n", $answerKeyLines);
                            }
                        } else {
                            $answerKeyString = $answerKey;
                        }
                    }

                    $qText = $session->exam->type == 'angka' ? 'Soal Penjumlahan Tabel Angka' : strip_tags($question->question_text);
                @endphp

                <tr>
                    <td style="text-align: center; vertical-align: top;">{{ $question->number }}</td>
                    <td style="vertical-align: top;">{{ $qText }}</td>
                    <td style="vertical-align: top;">{!! $answerString !!}</td>
                    <td style="vertical-align: top;">{!! nl2br(e($answerKeyString)) !!}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>