<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExportExcelViewTest extends TestCase
{
    public function test_export_includes_final_score_and_answer_keys_with_missing_key_fallback()
    {
        $session = (object) [
            'exam' => (object) [
                'name' => 'Tes Psikotes',
                'type' => 'mbti',
                'questions' => collect([
                    (object) [
                        'number' => 1,
                        'question_text' => 'Pertanyaan tanpa kunci',
                        'answer_key' => null,
                    ],
                    (object) [
                        'number' => 2,
                        'question_text' => 'Pertanyaan dengan kunci tabel',
                        'answer_key' => '{"Mendatar (Baris 1)":"18","Menurun (Kolom 1)":"25"}',
                    ],
                ]),
            ],
            'user' => (object) [
                'name' => 'Peserta HRD',
                'email' => 'hrd@example.com',
                'phone' => '08123456789',
                'position' => 'Staf',
            ],
            'userAnswers' => collect(),
            'status' => 'completed',
            'created_at' => '2026-12-09 09:40:21',
            'end_time' => null,
            'score' => 82.5,
        ];

        $html = view('admin.exams.export_excel', [
            'session' => $session,
            'verifyUser' => (object) [
                'name' => 'Peserta Verifikasi',
                'email' => 'verifikasi@example.com',
                'phone' => '08987654321',
                'position' => 'Admin',
            ],
            'imageAnswerFiles' => [],
        ])->render();

        $this->assertStringContainsString('82.50 / 100', $html);
        $this->assertStringContainsString('Waktu Mulai', $html);
        $this->assertStringContainsString('2026-12-09 09:40:21', $html);
        $this->assertStringContainsString('INFO PESERTA (DIISI HRD)', $html);
        $this->assertStringContainsString('INFO VERIFIKASI PESERTA (DIISI USER)', $html);
        $this->assertStringContainsString('Peserta HRD', $html);
        $this->assertStringContainsString('Peserta Verifikasi', $html);
        $this->assertStringContainsString('Tidak Ada Kunci Jawaban Pasti', $html);
        $this->assertStringContainsString('Mendatar (Baris 1): 18', $html);
        $this->assertStringContainsString('Menurun (Kolom 1): 25', $html);
        $this->assertStringContainsString('Kunci Jawaban', $html);
    }

    public function test_number_exam_formats_answer_keys_and_marks_each_question_result()
    {
        $session = (object) [
            'exam' => (object) [
                'name' => 'Tes Akuntansi Angka',
                'type' => 'angka',
                'questions' => collect([
                    (object) [
                        'number' => 1,
                        'question_text' => 'Soal angka benar',
                        'answer_key' => '{"Mendatar (Baris 1)":"1234567","Menurun (Kolom 1)":"2"}',
                    ],
                    (object) [
                        'number' => 2,
                        'question_text' => 'Soal angka sebagian salah',
                        'answer_key' => '{"Mendatar (Baris 1)":"1000","Menurun (Kolom 1)":"2000"}',
                    ],
                ]),
            ],
            'user' => (object) [
                'name' => 'Peserta',
                'email' => 'peserta@example.com',
                'phone' => '-',
                'position' => '-',
            ],
            'userAnswers' => collect([
                (object) [
                    'question_number' => 1,
                    'answers' => ['details' => [
                        'Mendatar (Baris 1)' => '1.234.567',
                        'Menurun (Kolom 1)' => '2',
                    ]],
                ],
                (object) [
                    'question_number' => 2,
                    'answers' => ['details' => [
                        'Mendatar (Baris 1)' => '1.000',
                        'Menurun (Kolom 1)' => '999',
                    ]],
                ],
            ]),
            'status' => 'completed',
            'created_at' => '2026-12-09 09:40:21',
            'end_time' => null,
            'score' => null,
        ];

        $html = view('admin.exams.export_excel', [
            'session' => $session,
            'verifyUser' => null,
            'imageAnswerFiles' => [],
        ])->render();

        $this->assertStringContainsString('Benar/Salah', $html);
        $this->assertStringContainsString('Mendatar (Baris 1): 1.234.567', $html);
        $this->assertStringContainsString('✅ Benar', $html);
        $this->assertStringContainsString('❌ Salah', $html);
        $this->assertStringContainsString('background-color: #26fe60;', $html);
        $this->assertStringContainsString('background-color: #f62b2b;', $html);

        $worksheet = (new \PhpOffice\PhpSpreadsheet\Reader\Html())
            ->loadFromString($html)
            ->getActiveSheet();
        $correctCount = 0;
        $incorrectCount = 0;
        $correctColors = [];
        $incorrectColors = [];

        foreach ($worksheet->getCellCollection()->getCoordinates() as $coordinate) {
            $cellValue = $worksheet->getCell($coordinate)->getValue();
            if ($cellValue === '✅ Benar') {
                $correctCount++;
                $correctColors[] = $worksheet->getStyle($coordinate)->getFill()->getStartColor()->getRGB();
            } elseif ($cellValue === '❌ Salah') {
                $incorrectCount++;
                $incorrectColors[] = $worksheet->getStyle($coordinate)->getFill()->getStartColor()->getRGB();
            }
        }

        $this->assertSame(3, $correctCount);
        $this->assertSame(1, $incorrectCount);
        $this->assertSame(['26fe60', '26fe60', '26fe60'], array_map('strtolower', $correctColors));
        $this->assertSame(['f62b2b'], array_map('strtolower', $incorrectColors));
    }

    public function test_export_embeds_image_answers_as_workbook_drawings()
    {
        $imagePath = tempnam(sys_get_temp_dir(), 'exam-answer-test-');
        $xlsxPath = tempnam(sys_get_temp_dir(), 'exam-export-test-');
        $image = imagecreatetruecolor(2, 2);
        imagepng($image, $imagePath);
        imagedestroy($image);

        try {
            $session = (object) [
                'exam' => (object) [
                    'name' => 'Tes Gambar',
                    'type' => 'uraian',
                    'questions' => collect([
                        (object) [
                            'number' => 1,
                            'question_text' => 'Gambar jawaban',
                            'answer_key' => null,
                        ],
                    ]),
                ],
                'user' => (object) [
                    'name' => 'Peserta',
                    'email' => 'peserta@example.com',
                    'phone' => '-',
                    'position' => '-',
                ],
                'userAnswers' => collect([
                    (object) [
                        'question_number' => 1,
                        'answers' => ['answer_text' => 'data:image/png;base64,not-shown-as-text'],
                    ],
                ]),
                'status' => 'completed',
                'created_at' => '2026-12-09 09:40:21',
                'end_time' => null,
                'score' => null,
            ];

            $html = view('admin.exams.export_excel', [
                'session' => $session,
                'verifyUser' => null,
                'imageAnswerFiles' => [1 => $imagePath],
            ])->render();

            $spreadsheet = (new \PhpOffice\PhpSpreadsheet\Reader\Html())->loadFromString($html);
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($xlsxPath);
            $exportedSpreadsheet = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($xlsxPath);

            $this->assertStringNotContainsString('data:image/png;base64,', $html);
            $this->assertCount(1, $exportedSpreadsheet->getActiveSheet()->getDrawingCollection());
        } finally {
            if (is_file($imagePath)) {
                unlink($imagePath);
            }
            if (is_file($xlsxPath)) {
                unlink($xlsxPath);
            }
        }
    }

    public function test_uploaded_files_are_exported_as_links()
    {
        $session = (object) [
            'exam' => (object) [
                'name' => 'Tes Kasus',
                'type' => 'soal_kasus',
                'questions' => collect([
                    (object) [
                        'number' => 1,
                        'question_text' => 'Unggah jawaban',
                        'answer_key' => null,
                    ],
                ]),
            ],
            'user' => (object) [
                'name' => 'Peserta',
                'email' => 'peserta@example.com',
                'phone' => '-',
                'position' => '-',
            ],
            'userAnswers' => collect([
                (object) [
                    'question_number' => 1,
                    'answers' => ['selected' => 'uploaded'],
                ],
            ]),
            'answer_file' => json_encode([
                ['name' => 'jawaban.pdf', 'path' => 'uploads/answers/1/jawaban.pdf'],
            ]),
            'status' => 'completed',
            'created_at' => '2026-12-09 09:40:21',
            'end_time' => null,
            'score' => null,
        ];

        $html = view('admin.exams.export_excel', [
            'session' => $session,
            'verifyUser' => null,
            'imageAnswerFiles' => [],
        ])->render();
        $spreadsheet = (new \PhpOffice\PhpSpreadsheet\Reader\Html())->loadFromString($html);
        $worksheet = $spreadsheet->getActiveSheet();
        $hyperlinkUrls = [];

        foreach ($worksheet->getCellCollection()->getCoordinates() as $coordinate) {
            $hyperlinkUrl = $worksheet->getCell($coordinate)->getHyperlink()->getUrl();
            if ($hyperlinkUrl !== '') {
                $hyperlinkUrls[] = $hyperlinkUrl;
            }
        }

        $this->assertStringContainsString('jawaban.pdf</a>', $html);
        $this->assertStringContainsString('uploads/answers/1/jawaban.pdf', $html);
        $this->assertContains(url('uploads/answers/1/jawaban.pdf'), $hyperlinkUrls);
    }
}
