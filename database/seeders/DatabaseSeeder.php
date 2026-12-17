<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /////////// USUARIOS ///////////
        $user = \App\Models\User::updateOrCreate(
            ['email' => "ligadeportivadivinonino2025@gmail.com"],
            [
                'ci' => "0000000000",
                'name' => "Liga Deportiva Barrial",
                'last_name' => "Divino Niño",
                'birthdate' => "1992-06-22",
                'country' => "Ecuador",
                'city' => "Quito",
                'cellphone' => "0984111628",
                'rol' => "Administrador",
                'img' => "https://upload.wikimedia.org/wikipedia/commons/thumb/c/c4/Ciclon.svg/1200px-Ciclon.svg.png",
                'password' => '123456789',
            ]
        );

        ////////// CHAMPIONSHIPS //////////
        $championship = \App\Models\Championship::updateOrCreate(
            ['name' => "Campeonato Apertura 2026"],
            [
                'type' => "categories",
                'start_date' => "2026-02-01",
                'end_date' => "2026-12-01",
                'status_championship' => "AC",
                'status' => "V",
            ]
        );

        ////////// CATEGORIAS //////////
        $category = \App\Models\Category::updateOrCreate(
            ['details' => "Senior"],
            [
                'gender' => "M",
                'description' => "La categoria Senior es una categoría de nivel superior.",
                'status' => "V",
            ]
        );

        ////////// EQUIPOS //////////
        $equipo = \App\Models\Equipo::updateOrCreate(
            ['abrebiatura' => "AC"],
            [
                'nombre_completo' => "Club Atlético Ciclón",
                'nombre_corto' => "C.A. Ciclón",
                'descripcion' => "Club deportivo de Ciudad de México.",
                'imagen' => "https://upload.wikimedia.org/wikipedia/commons/thumb/c/c4/Ciclon.svg/1200px-Ciclon.svg.png",
                'genre' => "M",
                'estado' => "V",
            ]
        );

        $equipo2 = \App\Models\Equipo::updateOrCreate(
            ['abrebiatura' => "RM"],
            [
                'nombre_completo' => "Real Madrid F.C.",
                'nombre_corto' => "Real Madrid",
                'descripcion' => "Club merengue de la liga barrial.",
                'imagen' => "https://upload.wikimedia.org/wikipedia/en/thumb/5/56/Real_Madrid_CF.svg/1200px-Real_Madrid_CF.svg.png",
                'genre' => "M",
                'estado' => "V",
            ]
        );

        ////////// ROL //////////
        $rol = \App\Models\Rol::updateOrCreate(
            ['name' => "Administrador"],
            [
                'description' => "Rol con funciones totales.",
                'status' => "V",
            ]
        );

        ////////// VOCALIA //////////
        $vocalia = \App\Models\Vocalia::updateOrCreate(
            ['details' => "Vocalia Fecha Nro.01"],
            [
                'description' => "Vocalia de la fecha Nro. 01",
                'price' => 10,
                'date_vacalia' => "2025-08-31",
                'status' => "V",
            ]
        );

        ////////// PLAYING SCHEDULES //////////
        $playing_schedule = \App\Models\playing_schedule::updateOrCreate(
            ['details' => "08h00"],
            [
                'description' => "Primer horario",
                'status' => "V",
            ]
        );

        ////////// REFEREE SANCTIONS //////////
        $referee_sanction = \App\Models\referee_sanction::updateOrCreate(
            ['details' => "Tarjeta Amarilla"],
            [
                'word_initials' => "T.A.",
                'description' => "Sanción de amonestación.",
                'price' => 0.50,
                'date_sanction' => "2025-08-31",
                'status' => "V",
            ]
        );

        ////////// PLAYERS //////////
        $player1 = \App\Models\Player::updateOrCreate(
            ['equipo_id' => $equipo->equipo_id, 'shirt_number' => 10],
            [
                'name' => "Romario",
                'last_name' => "Ferreira",
                'genre' => "M",
                'status' => "V",
            ]
        );

        $player2 = \App\Models\Player::updateOrCreate(
            ['equipo_id' => $equipo2->equipo_id, 'shirt_number' => 7],
            [
                'name' => "Gabriel",
                'last_name' => "Batistuta",
                'genre' => "M",
                'status' => "V",
            ]
        );

        ////////// MATCHES //////////
        $match = \App\Models\Matches::updateOrCreate(
            [
                'local_team_id' => $equipo->equipo_id,
                'visitor_team_id' => $equipo2->equipo_id,
                'match_date' => "2026-02-26",
            ],
            [
                'championship_category_id' => $category->id ?? 1,
                'playing_schedule_id' => $playing_schedule->playing_schedule_id,
                'vocalia_id' => $vocalia->vocalia_id,
                'status' => "V",
            ]
        );

        ////////// MATCH DETAILS //////////
        \App\Models\match_details::updateOrCreate(
            ['match_id' => $match->match_id, 'player_id' => $player1->player_id, 'event_type' => 'GOL'],
            [
                'equipo_id' => $equipo->equipo_id,
                'is_own_goal' => false,
                'minute' => 10,
                'period' => 1,
                'status' => 'V',
            ]
        );

        \App\Models\match_details::updateOrCreate(
            ['match_id' => $match->match_id, 'player_id' => $player2->player_id, 'event_type' => 'SANCTION'],
            [
                'equipo_id' => $equipo2->equipo_id,
                'referee_sanction_id' => $referee_sanction->referee_sanction_id,
                'minute' => 30,
                'period' => 1,
                'status' => 'V',
            ]
        );

        \App\Models\match_details::updateOrCreate(
            ['match_id' => $match->match_id, 'player_id' => $player2->player_id, 'event_type' => 'GOL'],
            [
                'equipo_id' => $equipo2->equipo_id,
                'is_own_goal' => false,
                'minute' => 80,
                'period' => 2,
                'status' => 'V',
            ]
        );

        /////////// TOURNAMENT PHASES ///////////
        $fases = [
            ['details' => "Todos contra todos", 'description' => "Consiste en que todos los equipos se enfrentan entre si contra todos"],
            ['details' => "Todos contra todos + Eliminatoria", 'description' => "Consiste en que todos los equipos se enfrentan entre si contra todos para llagar a las eliminatorias"],
            ['details' => "Eliminatoria", 'description' => "Consiste en que los equipos que no pueden enfrentar a todos los equipos se enfrentan a los equipos que pueden enfrentar a todos los equipos"],
        ];

        foreach ($fases as $fase) {
            \App\Models\tournament_phases::updateOrCreate(
                ['details' => $fase['details']],
                [
                    'description' => $fase['description'],
                    'status' => "V",
                ]
            );
        }
    
        /////////// ROLES Y PERMISOS ///////////
        $this->call(RolesAndPermissionsSeeder::class);
    }
}
