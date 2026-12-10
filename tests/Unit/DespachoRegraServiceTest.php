<?php

namespace Tests\Unit;

use App\Services\DespachoRegraService;
use PHPUnit\Framework\TestCase;

class DespachoRegraServiceTest extends TestCase
{
    const ECG = 1;
    const RAIO_X = 7;
    const CLIENTE = 900;
    const OUTRO_CLIENTE = 901;
    const ANA = 200;
    const BIA = 300;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_exclusividade_do_cliente_vence_a_geral()
    {
        $regras = [
            $this->regra(self::ANA, self::RAIO_X, 0),
            $this->regra(self::BIA, self::RAIO_X, self::CLIENTE),
        ];

        $this->assertSame([self::BIA], $this->donos($regras, $this->exame(self::RAIO_X, self::CLIENTE)));
        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::RAIO_X, self::OUTRO_CLIENTE)));
    }

    public function test_fora_do_periodo_fica_livre()
    {
        $regra = $this->regra(self::ANA, self::RAIO_X, 0);
        $regra->hora_inicial = '18:00:00';

        $this->assertSame([], $this->donos([$regra], $this->exame(self::RAIO_X, self::CLIENTE)));
    }

    public function test_dono_excluido_libera_o_cliente()
    {
        $regras = [
            $this->regra(self::ANA, self::RAIO_X, 0),
            $this->regra(self::ANA, self::RAIO_X, self::CLIENTE, 'EXCLUSAO'),
        ];

        $this->assertSame([], $this->donos($regras, $this->exame(self::RAIO_X, self::CLIENTE)));
        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::RAIO_X, self::OUTRO_CLIENTE)));
    }

    public function test_dono_indisponivel_nao_prende_o_exame()
    {
        $regras = [$this->regra(self::ANA, self::RAIO_X, 0)];

        $donos = $this->donos($regras, $this->exame(self::RAIO_X, self::CLIENTE), function () {
            return false;
        });

        $this->assertSame([], $donos);
    }

    public function test_emergencia_nao_tem_dono()
    {
        $exame = $this->exame(self::RAIO_X, self::CLIENTE);
        $exame->emergencia = 2;

        $this->assertSame([], $this->donos([$this->regra(self::ANA, self::RAIO_X, 0)], $exame));
    }

    public function test_incompleto_considera_so_regras_marcadas()
    {
        $marcada = $this->regra(self::ANA, self::ECG, 0);
        $marcada->incompleto = 1;
        $regras = [$marcada, $this->regra(self::BIA, self::ECG, self::CLIENTE)];

        $incompleto = $this->exame(self::ECG, self::CLIENTE);
        $incompleto->arquivo_exame = 'tracado.WXML';

        $this->assertSame([self::ANA], $this->donos($regras, $incompleto));
        $this->assertSame([self::BIA], $this->donos($regras, $this->exame(self::ECG, self::CLIENTE)));
    }

    public function test_cruzamento_de_periodo()
    {
        $service = new DespachoRegraService();

        $manha = $this->regra(self::ANA, self::RAIO_X, 0);
        $manha->hora_final = '11:59:00';

        $tarde = $this->regra(self::BIA, self::RAIO_X, 0);
        $tarde->hora_inicial = '12:00:00';

        $fimDeSemana = $this->regra(self::BIA, self::RAIO_X, 0);
        $fimDeSemana->dias = 'SAB,DOM';
        $manha->dias = 'SEG,SEX';

        $this->assertFalse($service->cruzaPeriodo($manha, $tarde));
        $this->assertFalse($service->cruzaPeriodo($manha, $fimDeSemana));
        $this->assertTrue($service->cruzaPeriodo($tarde, $fimDeSemana));
    }

    private function donos($regras, $exame, callable $disponivel = null)
    {
        $service = new DespachoRegraService();
        // sexta-feira, 10h
        $agora = mktime(10, 0, 0, 11, 27, 2026);

        return $service->getDonos($regras, $exame, $agora, $disponivel ?: function () {
            return true;
        });
    }

    private function regra($medicoId, $tipoExameId, $clienteId, $tipo = 'EXCLUSIVIDADE')
    {
        return (object) [
            'tipo' => $tipo,
            'empresa_id' => 500,
            'medico_id' => $medicoId,
            'tipo_exame_id' => $tipoExameId,
            'cliente_id' => $clienteId,
            'incompleto' => 0,
            'dias' => 'DOM,SEG,TER,QUA,QUI,SEX,SAB',
            'hora_inicial' => '00:00:00',
            'hora_final' => '23:59:00',
        ];
    }

    private function exame($tipoExameId, $clienteId)
    {
        return (object) [
            'id' => 1,
            'empresa_id' => 500,
            'exame_id' => $tipoExameId,
            'cliente_id' => $clienteId,
            'emergencia' => 0,
            'arquivo_exame' => null,
            'arquivo_imagem' => null,
        ];
    }
}
