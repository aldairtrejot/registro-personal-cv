<?php

namespace Tests\Feature;

use App\Http\Controllers\Cv\WizardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RegistroWizardRetomarTest extends TestCase
{
    private const CURP = 'PAAA900101HDFRRN01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['url']->forceRootUrl('http://localhost');
        config([
            'database.default' => 'wizard_test',
            'database.connections.wizard_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'logging.default' => 'null',
        ]);
        DB::statement("ATTACH DATABASE ':memory:' AS profesionalizacion");
        DB::statement('CREATE TABLE profesionalizacion.tbl_empleados (
            id_tbl_empleados INTEGER PRIMARY KEY, curp TEXT, nombre TEXT, primer_apellido TEXT,
            segundo_apellido TEXT, correo TEXT, puesto_actual TEXT, fecha_inicio_puesto TEXT,
            area_adscripcion TEXT, id_puesto INTEGER, id_unidad_adscripcion INTEGER, estatus_cv INTEGER,
            creado_en TEXT, actualizado_en TEXT)');
        DB::statement('CREATE TABLE profesionalizacion.cat_puestos (id_puesto INTEGER PRIMARY KEY, nombre TEXT)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_experiencia_laboral (
            id_tbl_cv_experiencia_laboral INTEGER PRIMARY KEY, id_tbl_empleados INTEGER,
            fecha_inicio TEXT, fecha_termino TEXT, sector TEXT, puesto TEXT, institucion TEXT,
            campo_experiencia TEXT, orden INTEGER)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_estudios_academicos (
            id_tbl_cv_estudios_academicos INTEGER PRIMARY KEY, id_tbl_empleados INTEGER,
            institucion TEXT, id_pais INTEGER, pais TEXT, id_nivel_estudios INTEGER, nivel TEXT,
            numero_cedula TEXT, carrera_generica TEXT, carrera_especifica TEXT, area_estudios TEXT)');
        DB::statement('CREATE TABLE profesionalizacion.tbl_cv_cursos_capacitaciones (
            id_tbl_cv_cursos_capacitaciones INTEGER PRIMARY KEY, id_tbl_empleados INTEGER,
            periodo TEXT, nombre_curso TEXT, institucion TEXT, orden INTEGER)');
        $this->migration()->up();
        DB::table('profesionalizacion.tbl_empleados')->insert([
            'id_tbl_empleados' => 1, 'curp' => self::CURP, 'nombre' => 'PRUEBA',
            'primer_apellido' => 'APELLIDO', 'segundo_apellido' => 'SEGUNDO',
            'correo' => 'prueba@example.test', 'estatus_cv' => 3, 'nacionalidad' => 'NACIONAL',
            'puesto_actual' => 'PUESTO GUARDADO', 'id_puesto_especifico' => 8,
            'id_unidad_adscripcion' => 2, 'id_coordinacion' => 7,
            'fecha_inicio_puesto' => '2020-01-01', 'area_adscripcion' => 'UNIDAD - COORDINACION',
        ]);
        DB::table('profesionalizacion.tbl_cv_experiencia_laboral')->insert([
            'id_tbl_empleados' => 1, 'puesto' => 'EXPERIENCIA GUARDADA', 'campo_experiencia' => 'CAMPO', 'orden' => 1,
        ]);
        DB::table('profesionalizacion.tbl_cv_estudios_academicos')->insert([
            'id_tbl_empleados' => 1, 'institucion' => 'UNIVERSIDAD', 'id_pais' => 1, 'pais' => 'MEXICO',
            'id_nivel_estudios' => 2, 'nivel' => 'LICENCIATURA', 'numero_cedula' => '0000123',
            'carrera_generica' => 'SALUD', 'carrera_especifica' => 'MEDICINA', 'area_estudios' => 'SALUD',
            'id_carrera_especifica' => 3, 'id_carrera_generica' => 4, 'id_area_estudios' => 5,
        ]);
        DB::table('profesionalizacion.tbl_cv_cursos_capacitaciones')->insert([
            'id_tbl_empleados' => 1, 'periodo' => '01/01/2025 - 31/01/2025',
            'nombre_curso' => 'CURSO GUARDADO', 'institucion' => 'INSTITUCION', 'orden' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('wizard_test');
        parent::tearDown();
    }

    public function test_access_returns_every_saved_section_and_only_the_selected_employee(): void
    {
        DB::table('profesionalizacion.tbl_empleados')->insert(['id_tbl_empleados' => 2, 'curp' => 'PAAA900101HDFRRN02']);
        DB::table('profesionalizacion.tbl_cv_experiencia_laboral')->insert([
            'id_tbl_empleados' => 2, 'puesto' => 'OTRA PERSONA', 'orden' => 1,
        ]);
        foreach (['validar-curp', 'validate-token'] as $endpoint) {
            $this->postJson('/api/cv/'.$endpoint, ['curp' => strtolower(self::CURP), 'correo' => 'prueba@example.test'])
                ->assertOk()->assertJsonPath('empleado.nacionalidad', 'NACIONAL')
                ->assertJsonPath('empleado.id_coordinacion', 7)
                ->assertJsonCount(1, 'experiencias')
                ->assertJsonPath('experiencias.0.campo_experiencia', 'CAMPO')
                ->assertJsonPath('estudios.numero_cedula', '0000123')
                ->assertJsonPath('estudios.id_carrera_especifica', 3)
                ->assertJsonPath('cursos.0.nombre_curso', 'CURSO GUARDADO');
        }
    }

    public function test_editing_personal_data_preserves_other_sections_and_omitted_optional_fields(): void
    {
        $before = $this->savedSections();
        $this->postJson('/api/cv/datos-personales', [
            'curp' => self::CURP, 'correo' => 'prueba@example.test', 'nombres' => 'NUEVO NOMBRE',
            'primer_apellido' => 'APELLIDO', 'nacionalidad' => 'EXTRANJERO',
        ])->assertOk();
        $this->assertSame($before, $this->savedSections());
        $employee = DB::table('profesionalizacion.tbl_empleados')->first();
        $this->assertSame('NUEVO NOMBRE', $employee->nombre);
        $this->assertSame('EXTRANJERO', $employee->nacionalidad);
        $this->assertSame('SEGUNDO', $employee->segundo_apellido);
        $this->assertSame('PUESTO GUARDADO', $employee->puesto_actual);
        $this->assertSame(8, $employee->id_puesto_especifico);
        $this->assertSame(7, $employee->id_coordinacion);
    }

    public function test_personal_and_academic_selections_are_persisted_for_next_access(): void
    {
        $this->postJson('/api/cv/datos-personales', [
            'curp' => self::CURP, 'correo' => 'prueba@example.test', 'nombres' => 'PRUEBA',
            'primer_apellido' => 'APELLIDO', 'nacionalidad' => 'EXTRANJERO',
            'id_puesto_especifico' => 9, 'id_coordinacion' => 10,
        ])->assertOk();
        $this->postJson('/api/cv/estudios', [
            'curp' => self::CURP, 'institucion' => 'OTRA UNIVERSIDAD', 'id_pais' => 1, 'pais' => 'MEXICO',
            'id_nivel_estudios' => 2, 'nivel' => 'LICENCIATURA', 'carrera_generica' => 'SALUD',
            'carrera_especifica' => 'MEDICINA', 'area_estudios' => 'SALUD',
            'id_carrera_especifica' => 11, 'id_carrera_generica' => 12, 'id_area_estudios' => 13,
        ])->assertOk();
        $this->postJson('/api/cv/validar-curp', ['curp' => self::CURP, 'correo' => 'prueba@example.test'])
            ->assertOk()->assertJsonPath('empleado.nacionalidad', 'EXTRANJERO')
            ->assertJsonPath('empleado.id_puesto_especifico', 9)->assertJsonPath('empleado.id_coordinacion', 10)
            ->assertJsonPath('estudios.id_carrera_especifica', 11)->assertJsonPath('estudios.id_carrera_generica', 12)
            ->assertJsonPath('estudios.id_area_estudios', 13)->assertJsonPath('estudios.numero_cedula', '0000123');
    }

    public function test_submitting_without_a_course_payload_preserves_existing_courses(): void
    {
        $before = $this->savedSections();
        $this->postJson('/api/cv/cursos', ['curp' => self::CURP, 'enviar' => true])->assertOk();
        $this->assertSame($before, $this->savedSections());
        $this->assertSame(2, DB::table('profesionalizacion.tbl_empleados')->value('estatus_cv'));
    }

    public function test_explicitly_empty_course_list_clears_only_courses(): void
    {
        $this->postJson('/api/cv/cursos', ['curp' => self::CURP, 'cursos' => []])->assertOk();
        $this->assertSame(0, DB::table('profesionalizacion.tbl_cv_cursos_capacitaciones')->count());
        $this->assertSame(1, DB::table('profesionalizacion.tbl_cv_experiencia_laboral')->count());
    }

    public function test_empty_experience_object_does_not_erase_saved_experiences(): void
    {
        $before = $this->savedSections();
        $this->postJson('/api/cv/experiencias', ['curp' => self::CURP, 'experiencias' => [[]]])->assertUnprocessable();
        $this->assertSame($before, $this->savedSections());
    }

    public function test_failed_replacements_roll_back_old_experiences_and_courses(): void
    {
        foreach ([
            ['tbl_cv_experiencia_laboral', 'puesto', 'saveExperiencias', 'experiencias', ['puesto' => 'PRIMERO'], ['puesto' => 'FALLAR']],
            ['tbl_cv_cursos_capacitaciones', 'nombre_curso', 'saveCursos', 'cursos',
                ['nombre' => 'PRIMERO', 'periodo' => '2025', 'institucion' => 'PRUEBA'],
                ['nombre' => 'FALLAR', 'periodo' => '2025', 'institucion' => 'PRUEBA']],
        ] as [$table, $column, $method, $field, $first, $second]) {
            $before = $this->savedSections();
            DB::statement("CREATE TRIGGER profesionalizacion.fail_{$table} BEFORE INSERT ON {$table}
                WHEN NEW.{$column} = 'FALLAR' BEGIN SELECT RAISE(ABORT, 'fallo sintetico'); END");
            try {
                app(WizardController::class)->{$method}(Request::create('/', 'POST', [
                    'curp' => self::CURP, $field => [$first, $second], 'enviar' => true,
                ]));
                $this->fail('Se esperaba el fallo sintético de la segunda inserción.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertSame($before, $this->savedSections());
                $this->assertSame(3, DB::table('profesionalizacion.tbl_empleados')->value('estatus_cv'));
            }
        }
    }

    public function test_selection_migration_is_repeatable_and_preserves_existing_data(): void
    {
        $before = $this->savedSections();
        $this->migration()->up();
        $this->migration()->down();
        $this->assertSame($before, $this->savedSections());
        $this->assertTrue(Schema::hasColumns('profesionalizacion.tbl_empleados', ['nacionalidad', 'id_coordinacion']));
    }

    public function test_start_date_accepts_first_and_sixteenth_including_today(): void
    {
        foreach (['2024-02-01', '2024-02-16', '2026-12-01', '2026-12-16'] as $fecha) {
            $this->travelTo(\Carbon\Carbon::parse('2026-12-16 12:00:00', 'America/Mexico_City'));
            $this->postJson('/api/cv/datos-personales', $this->personalDataWithDate($fecha))->assertOk();
            $this->assertSame($fecha, DB::table('profesionalizacion.tbl_empleados')->value('fecha_inicio_puesto'));
        }
        $this->travelBack();
    }

    public function test_start_date_rejects_other_days_and_invalid_dates_without_changing_saved_data(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00', 'America/Mexico_City'));
        $before = json_encode(DB::table('profesionalizacion.tbl_empleados')->first());
        foreach (['2026-11-02', '2026-11-15', '2026-11-17', '2026-11-30', '2026-10-31', '2026-02-30', '2026-13-01', '2026-11-1'] as $fecha) {
            $this->postJson('/api/cv/datos-personales', $this->personalDataWithDate($fecha))
                ->assertUnprocessable()->assertJsonValidationErrors('fecha_inicio');
            $this->assertSame($before, json_encode(DB::table('profesionalizacion.tbl_empleados')->first()));
        }
        $this->travelBack();
    }

    public function test_start_date_still_rejects_future_first_and_sixteenth(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00', 'America/Mexico_City'));
        foreach (['2026-12-16', '2027-01-01'] as $fecha) {
            $this->postJson('/api/cv/datos-personales', $this->personalDataWithDate($fecha))
                ->assertUnprocessable()->assertJsonValidationErrors('fecha_inicio');
        }
        $this->assertSame('2020-01-01', DB::table('profesionalizacion.tbl_empleados')->value('fecha_inicio_puesto'));
        $this->travelBack();
    }

    private function personalDataWithDate(string $fecha): array
    {
        return [
            'curp' => self::CURP, 'correo' => 'prueba@example.test', 'nombres' => 'PRUEBA',
            'primer_apellido' => 'APELLIDO', 'nacionalidad' => 'NACIONAL', 'fecha_inicio' => $fecha,
        ];
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_07_000001_add_wizard_selections_to_cv.php');
    }

    private function savedSections(): array
    {
        return array_map(fn ($table) => json_encode(DB::table('profesionalizacion.'.$table)->get()), [
            'tbl_cv_experiencia_laboral', 'tbl_cv_estudios_academicos', 'tbl_cv_cursos_capacitaciones',
        ]);
    }
}
