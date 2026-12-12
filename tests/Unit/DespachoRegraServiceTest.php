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
    const CAIO = 400;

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

    public function test_exclusao_do_mesmo_cliente_anula_a_exclusividade()
    {
        $service = new DespachoRegraService();

        $exclusividade = $this->regra(self::ANA, self::ECG, self::CLIENTE);
        $exclusao = $this->regra(self::ANA, self::ECG, self::CLIENTE, 'EXCLUSAO');

        $this->assertTrue($service->colidemNoMedico($exclusividade, $exclusao));
        $this->assertTrue($service->colidemNoMedico($exclusao, $exclusividade));
    }

    public function test_exclusao_geral_anula_qualquer_exclusividade()
    {
        $service = new DespachoRegraService();

        $exclusividade = $this->regra(self::ANA, self::ECG, self::CLIENTE);
        $exclusao = $this->regra(self::ANA, self::ECG, 0, 'EXCLUSAO');

        $this->assertTrue($service->colidemNoMedico($exclusividade, $exclusao));
    }

    public function test_exclusao_de_outro_cliente_nao_colide()
    {
        $service = new DespachoRegraService();

        $geral = $this->regra(self::ANA, self::ECG, 0);
        $exclusao = $this->regra(self::ANA, self::ECG, self::CLIENTE, 'EXCLUSAO');
        $doCliente = $this->regra(self::ANA, self::ECG, self::OUTRO_CLIENTE);

        $this->assertFalse($service->colidemNoMedico($geral, $exclusao));
        $this->assertFalse($service->colidemNoMedico($doCliente, $exclusao));
    }

    public function test_exclusao_repetida_colide_so_no_mesmo_cliente()
    {
        $service = new DespachoRegraService();

        $a = $this->regra(self::ANA, self::ECG, self::CLIENTE, 'EXCLUSAO');
        $b = $this->regra(self::ANA, self::ECG, self::CLIENTE, 'EXCLUSAO');
        $c = $this->regra(self::ANA, self::ECG, self::OUTRO_CLIENTE, 'EXCLUSAO');

        $this->assertTrue($service->colidemNoMedico($a, $b));
        $this->assertFalse($service->colidemNoMedico($a, $c));
    }

    public function test_dias_com_virgula_sobrando_nao_cruzam_sozinhos()
    {
        $service = new DespachoRegraService();

        $a = $this->regra(self::ANA, self::ECG, 0);
        $a->dias = ',DOM';
        $b = $this->regra(self::ANA, self::ECG, 0);
        $b->dias = ',SEG';

        $this->assertSame(['DOM', 'SEG'], $service->getDias(',DOM, SEG,'));
        $this->assertFalse($service->cruzaPeriodo($a, $b));
    }

    public function test_reserva_maxima_atingida_so_com_limite_preenchido()
    {
        $service = new DespachoRegraService();

        $this->assertFalse($service->isReservaMaximaAtingida(null, 9999));
        $this->assertFalse($service->isReservaMaximaAtingida(500, 499));
        $this->assertTrue($service->isReservaMaximaAtingida(500, 500));
        $this->assertTrue($service->isReservaMaximaAtingida(500, 501));
    }

    public function test_dono_que_atingiu_o_maximo_libera_o_exame()
    {
        $regras = [
            $this->regra(self::ANA, self::ECG, 0),
        ];
        $exame = $this->exame(self::ECG, self::CLIENTE);

        $this->assertSame([self::ANA], $this->donos($regras, $exame));
        $this->assertSame([], $this->donos($regras, $exame, function () {
            return false;
        }));
    }

    public function test_regra_so_de_cliente_vale_para_qualquer_tipo_de_exame()
    {
        $regras = [$this->regra(self::ANA, 0, self::CLIENTE)];

        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::ECG, self::CLIENTE)));
        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::RAIO_X, self::CLIENTE)));
        $this->assertSame([], $this->donos($regras, $this->exame(self::ECG, self::OUTRO_CLIENTE)));
    }

    public function test_regra_so_de_exame_vale_para_qualquer_cliente()
    {
        $regras = [$this->regra(self::ANA, self::ECG, 0)];

        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::ECG, self::CLIENTE)));
        $this->assertSame([], $this->donos($regras, $this->exame(self::RAIO_X, self::CLIENTE)));
    }

    public function test_cliente_e_exame_vencem_so_cliente_e_so_exame()
    {
        $regras = [
            $this->regra(self::ANA, 0, self::CLIENTE),
            $this->regra(self::BIA, self::ECG, 0),
            $this->regra(self::CAIO, self::ECG, self::CLIENTE),
        ];

        $this->assertSame([self::CAIO], $this->donos($regras, $this->exame(self::ECG, self::CLIENTE)));
        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::RAIO_X, self::CLIENTE)));
        $this->assertSame([self::BIA], $this->donos($regras, $this->exame(self::ECG, self::OUTRO_CLIENTE)));
    }

    public function test_exclusao_so_de_cliente_barra_o_medico_em_qualquer_exame()
    {
        $regras = [
            $this->regra(self::ANA, self::ECG, 0),
            $this->regra(self::ANA, 0, self::CLIENTE, 'EXCLUSAO'),
        ];

        $this->assertSame([], $this->donos($regras, $this->exame(self::ECG, self::CLIENTE)));
        $this->assertSame([self::ANA], $this->donos($regras, $this->exame(self::ECG, self::OUTRO_CLIENTE)));
    }

    public function test_escopos_que_se_cruzam_sem_conter_se_atrapalham()
    {
        $service = new DespachoRegraService();

        $clienteX = $this->regra(self::ANA, 0, self::CLIENTE);
        $ecg = $this->regra(self::BIA, self::ECG, 0);
        $ecgClienteX = $this->regra(self::BIA, self::ECG, self::CLIENTE);
        $raioXOutro = $this->regra(self::BIA, self::RAIO_X, self::OUTRO_CLIENTE);

        // cruzam: ECG do cliente X cai nos dois, e um não contém o outro
        $this->assertTrue($service->escoposSeAtrapalham($clienteX, $ecg));
        // um dentro do outro vale: a mais específica vence
        $this->assertFalse($service->escoposSeAtrapalham($ecgClienteX, $ecg));
        $this->assertFalse($service->escoposSeAtrapalham($ecgClienteX, $clienteX));
        // iguais atrapalham
        $this->assertTrue($service->escoposSeAtrapalham($ecg, $this->regra(self::ANA, self::ECG, 0)));
        // sem exame em comum
        $this->assertFalse($service->escoposSeAtrapalham($clienteX, $raioXOutro));
    }

    public function test_exclusao_so_cobre_a_exclusividade_se_contiver_o_escopo_dela()
    {
        $service = new DespachoRegraService();

        $exclusividade = $this->regra(self::ANA, self::ECG, self::CLIENTE);

        $this->assertTrue($service->colidemNoMedico($exclusividade, $this->regra(self::ANA, 0, self::CLIENTE, 'EXCLUSAO')));
        $this->assertTrue($service->colidemNoMedico($exclusividade, $this->regra(self::ANA, self::ECG, 0, 'EXCLUSAO')));
        // exclusão de outro cliente, ou de outro exame, só tira uma parte
        $geral = $this->regra(self::ANA, self::ECG, 0);
        $this->assertFalse($service->colidemNoMedico($geral, $this->regra(self::ANA, 0, self::CLIENTE, 'EXCLUSAO')));
        $this->assertFalse($service->colidemNoMedico($geral, $this->regra(self::ANA, self::RAIO_X, self::CLIENTE, 'EXCLUSAO')));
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
