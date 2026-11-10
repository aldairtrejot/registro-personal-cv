<?php

namespace Tests\Feature;

use App\Services\Cv\CvFichaPdfService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class CvFichaPdfOrdenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'pdf_orden_test',
            'database.connections.pdf_orden_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);

        Schema::create('tbl_cv_experiencia_laboral', function (Blueprint $table) {
            $table->increments('id_tbl_cv_experiencia_laboral');
            $table->integer('id_tbl_empleados');
            $table->string('puesto');
            $table->date('fecha_inicio')->nullable();
        });

        Schema::create('tbl_cv_cursos_capacitaciones', function (Blueprint $table) {
            $table->increments('id_tbl_cv_cursos_capacitaciones');
            $table->integer('id_tbl_empleados');
            $table->string('nombre_curso');
            $table->string('periodo')->nullable();
        });
    }

    protected function tearDown(): void
    {
        DB::purge('pdf_orden_test');
        parent::tearDown();
    }

    public function test_experiencias_use_start_date_before_id_and_select_the_three_most_recent(): void
    {
        foreach ([
            ['Reciente', '2026-01-01'],
            ['Empate primero', '2025-01-01'],
            ['Empate segundo', '2025-01-01'],
            ['Antiguo guardado despues', '2020-01-01'],
            ['Sin fecha', null],
        ] as [$puesto, $fecha]) {
            DB::table('tbl_cv_experiencia_laboral')->insert([
                'id_tbl_empleados' => 1, 'puesto' => $puesto, 'fecha_inicio' => $fecha,
            ]);
        }
        DB::table('tbl_cv_experiencia_laboral')->insert([
            'id_tbl_empleados' => 2, 'puesto' => 'Otro empleado', 'fecha_inicio' => '2027-01-01',
        ]);

        $this->assertSame(
            ['Reciente', 'Empate segundo', 'Empate primero'],
            array_column($this->cargar('cargarExperiencias'), 'puesto')
        );
    }

    public function test_experiencias_without_dates_follow_dated_records(): void
    {
        DB::table('tbl_cv_experiencia_laboral')->insert([
            ['id_tbl_empleados' => 1, 'puesto' => 'Con fecha', 'fecha_inicio' => '2020-01-01'],
            ['id_tbl_empleados' => 1, 'puesto' => 'Sin fecha', 'fecha_inicio' => null],
        ]);

        $this->assertSame(['Con fecha', 'Sin fecha'], array_column($this->cargar('cargarExperiencias'), 'puesto'));
    }

    public function test_cursos_parse_period_dates_and_put_invalid_or_missing_dates_last(): void
    {
        $this->insertarCursos([
            ['Reciente', '01/01/2026 - 15/01/2026'],
            ['Intermedio ISO', '2025-06-01 - 2025-06-15'],
            ['Antiguo', '31/12/2024 - 01/01/2025'],
            ['Fecha imposible', '31/02/2027 - 01/03/2027'],
            ['Sin fecha', null],
        ]);

        $this->assertSame(
            ['Reciente', 'Intermedio ISO', 'Antiguo', 'Sin fecha', 'Fecha imposible'],
            array_column($this->cargar('cargarCursos'), 'nombre')
        );
    }

    public function test_cursos_are_sorted_before_limiting_to_five(): void
    {
        $this->insertarCursos([
            ['2026', '01/01/2026 - 02/01/2026'],
            ['2025', '01/01/2025 - 02/01/2025'],
            ['2024', '01/01/2024 - 02/01/2024'],
            ['2023', '01/01/2023 - 02/01/2023'],
            ['2022', '01/01/2022 - 02/01/2022'],
            ['2021', '01/01/2021 - 02/01/2021'],
        ]);
        DB::table('tbl_cv_cursos_capacitaciones')->insert([
            'id_tbl_empleados' => 2, 'nombre_curso' => 'Otro empleado', 'periodo' => '01/01/2027 - 02/01/2027',
        ]);

        $this->assertSame(['2026', '2025', '2024', '2023', '2022'], array_column($this->cargar('cargarCursos'), 'nombre'));
    }

    public function test_cursos_support_separate_date_columns_and_preserve_displayed_period(): void
    {
        Schema::table('tbl_cv_cursos_capacitaciones', function (Blueprint $table) {
            $table->date('fecha_inicio')->nullable();
        });
        DB::table('tbl_cv_cursos_capacitaciones')->insert([
            ['id_tbl_empleados' => 1, 'nombre_curso' => 'Reciente', 'periodo' => 'Periodo original', 'fecha_inicio' => '2026-01-01'],
            ['id_tbl_empleados' => 1, 'nombre_curso' => 'Antiguo', 'periodo' => null, 'fecha_inicio' => '2024-01-01'],
        ]);

        $cursos = $this->cargar('cargarCursos');
        $this->assertSame(['Reciente', 'Antiguo'], array_column($cursos, 'nombre'));
        $this->assertSame(['Periodo original', '01/01/2024'], array_column($cursos, 'periodo'));
    }

    private function insertarCursos(array $cursos): void
    {
        foreach ($cursos as [$nombre, $periodo]) {
            DB::table('tbl_cv_cursos_capacitaciones')->insert([
                'id_tbl_empleados' => 1, 'nombre_curso' => $nombre, 'periodo' => $periodo,
            ]);
        }
    }

    private function cargar(string $method): array
    {
        return (new ReflectionMethod(CvFichaPdfService::class, $method))->invoke(new CvFichaPdfService(), 1);
    }
}
