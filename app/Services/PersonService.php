<?php

namespace App\Services;

use App\Models\Person;
use App\Rules\CedulaEcuador;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Alta y actualización de personas, compartida por jugadores y dirigentes.
 * La cédula identifica a la persona: si ya existe, se reutiliza y solo se
 * completan los datos que lleguen (nunca se borran datos con campos vacíos).
 */
class PersonService
{
    // Reglas de los datos personales. $prefijo permite reutilizarlas.
    public static function rules(?int $personIdIgnorar = null, bool $requerirNacimiento = false): array
    {
        return [
            'document_type' => ['nullable', 'in:CI,PA'],
            'ci' => array_filter([
                'required', 'string', 'max:20',
                Rule::unique('persons', 'ci')->ignore($personIdIgnorar, 'person_id'),
            ]),
            'name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'birthdate' => [$requerirNacimiento ? 'required' : 'nullable', 'date', 'before:today'],
            'genre' => ['nullable', 'in:M,F'],
            'phone1' => ['nullable', 'string', 'max:15'],
            'phone2' => ['nullable', 'string', 'max:15'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public static function messages(): array
    {
        return [
            'ci.required' => 'La cédula es obligatoria.',
            'ci.unique' => 'Ya existe otra persona con esa cédula.',
            'name.required' => 'Los nombres son obligatorios.',
            'last_name.required' => 'Los apellidos son obligatorios.',
            'birthdate.required' => 'La fecha de nacimiento es obligatoria.',
            'birthdate.before' => 'La fecha de nacimiento debe ser anterior a hoy.',
            'genre.in' => 'El género debe ser M o F.',
            'email.email' => 'El correo no es válido.',
            'photo.image' => 'La foto debe ser una imagen.',
            'photo.max' => 'La foto no puede pesar más de 2 MB.',
        ];
    }

    // Solo cédulas (CI) se validan con el algoritmo ecuatoriano; pasaportes no.
    public static function cedulaInvalida(Request $request): ?string
    {
        $tipo = $request->input('document_type', 'CI');
        if ($tipo === 'CI' && !CedulaEcuador::esValida(self::normalizarCi($request->input('ci')))) {
            return 'La cédula no es válida.';
        }
        return null;
    }

    public static function normalizarCi($ci): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $ci));
    }

    public static function buscarPorCi($ci): ?Person
    {
        $ci = self::normalizarCi($ci);
        return $ci === '' ? null : Person::where('ci', $ci)->first();
    }

    // Crea la persona o completa la existente con los datos que lleguen.
    public static function guardar(Request $request, ?Person $persona = null): Person
    {
        $persona ??= self::buscarPorCi($request->input('ci')) ?? new Person(['status' => 'V']);

        $mapa = [
            'document_type' => 'document_type',
            'name' => 'names',
            'last_name' => 'last_names',
            'birthdate' => 'birthdate',
            'genre' => 'gender',
            'phone1' => 'phone1',
            'phone2' => 'phone2',
            'email' => 'email',
            'address' => 'address',
        ];
        foreach ($mapa as $campoRequest => $campoPersona) {
            if ($request->filled($campoRequest)) {
                $valor = $request->input($campoRequest);
                $persona->{$campoPersona} = in_array($campoPersona, ['names', 'last_names'], true)
                    ? mb_strtoupper(trim($valor))
                    : $valor;
            }
        }
        if ($request->filled('ci')) {
            $persona->ci = self::normalizarCi($request->input('ci'));
        }

        if ($request->hasFile('photo')) {
            $anterior = $persona->photo;
            $persona->photo = self::subirFoto($request->file('photo'));
            if ($anterior) {
                Storage::disk('public')->delete($anterior);
            }
        }

        $persona->save();
        return $persona;
    }

    private static function subirFoto(UploadedFile $archivo): string
    {
        $nombre = Str::random(20) . '.' . $archivo->extension();
        return Storage::disk('public')->putFileAs('personas', $archivo, $nombre);
    }
}
