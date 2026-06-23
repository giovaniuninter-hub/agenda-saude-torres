let horarioSelecionado = null;
let slotInfo           = null;
let todosMedicos       = [];

async function carregarFiltros() {
    const [resEsp, resMed] = await Promise.all([
        API.get('/horarios.php?acao=especialidades'),
        API.get('/horarios.php?acao=medicos'),
    ]);

    if (resEsp.ok) {
        const sel = document.getElementById('filtro-especialidade');
        resEsp.dados.forEach(e => {
            sel.insertAdjacentHTML('beforeend', `<option value="${e.id}">${e.nome}</option>`);
        });
    }

    if (resMed.ok) {
        todosMedicos = resMed.dados;
        preencherMedicos(todosMedicos);
    }
}

function preencherMedicos(lista) {
    const sel = document.getElementById('filtro-medico');
    const valorAtual = sel.value;
    sel.innerHTML = '<option value="">Todos os médicos</option>';
    lista.forEach(m => {
        sel.insertAdjacentHTML('beforeend', `<option value="${m.id}">${m.nome} — ${m.especialidade}</option>`);
    });
    if (lista.some(m => String(m.id) === valorAtual)) {
        sel.value = valorAtual;
    }
}

async function carregarHorarios() {
    const grade  = document.getElementById('grade-horarios');
    const filtro = document.getElementById('filtro-datas');
    const espId  = document.getElementById('filtro-especialidade').value;
    const medId  = document.getElementById('filtro-medico').value;

    grade.innerHTML  = '<p>Carregando horários...</p>';
    filtro.innerHTML = '';
    horarioSelecionado = null;
    slotInfo           = null;
    atualizarBotaoAgendar();

    let url = '/horarios.php?acao=disponiveis';
    if (espId) url += `&especialidade_id=${espId}`;
    if (medId) url += `&medico_id=${medId}`;

    const res = await API.get(url);

    if (!res.ok) {
        grade.innerHTML = `<p class="alerta alerta-erro">${res.erro}</p>`;
        return;
    }

    if (!res.dados.length) {
        grade.innerHTML = '<p>Nenhum horário disponível para os filtros selecionados.</p>';
        return;
    }

    // Agrupa por data
    const porData = {};
    res.dados.forEach(h => {
        const data = h.data_hora.split(' ')[0];
        if (!porData[data]) porData[data] = [];
        porData[data].push(h);
    });

    const datas = Object.keys(porData);

    // Pílulas de data (só renderiza se houver mais de 1 data)
    if (datas.length > 1) {
        let pilulasHtml = '<div class="pilulas-data mt-2 mb-1">';
        pilulasHtml += '<button class="pilula ativo" data-data="">Todas</button>';
        datas.forEach(data => {
            const dataFmt   = formatarData(data);
            const diaSemana = new Date(data + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'short' });
            const label     = diaSemana.replace('.', '') + ', ' + dataFmt;
            pilulasHtml += `<button class="pilula" data-data="${data}">${label}</button>`;
        });
        pilulasHtml += '</div>';
        filtro.innerHTML = pilulasHtml;

        filtro.querySelectorAll('.pilula').forEach(p => {
            p.addEventListener('click', () => {
                filtro.querySelectorAll('.pilula').forEach(x => x.classList.remove('ativo'));
                p.classList.add('ativo');
                const dataFiltro = p.dataset.data;
                grade.querySelectorAll('.grupo-data').forEach(g => {
                    g.style.display = (!dataFiltro || g.dataset.data === dataFiltro) ? '' : 'none';
                });
                // Deseleciona horario se ele estiver numa secao ocultada
                if (dataFiltro && horarioSelecionado) {
                    const cardSel = grade.querySelector('.card-horario.selecionado');
                    if (cardSel) {
                        const grupoCard = cardSel.closest('.grupo-data');
                        if (grupoCard && grupoCard.dataset.data !== dataFiltro) {
                            cardSel.classList.remove('selecionado');
                            horarioSelecionado = null;
                            slotInfo           = null;
                            atualizarBotaoAgendar();
                        }
                    }
                }
            });
        });
    }

    // Grade de horários agrupada por data
    let html = '';
    for (const [data, horarios] of Object.entries(porData)) {
        const dataFmt   = formatarData(data);
        const diaSemana = new Date(data + 'T12:00:00').toLocaleDateString('pt-BR', { weekday: 'long' });
        html += `<div class="grupo-data" data-data="${data}">`;
        html += `<h3 class="mt-3 mb-1" style="text-transform:capitalize">${diaSemana}, ${dataFmt}</h3>`;
        html += '<div class="grade-horarios mb-2">';
        horarios.forEach(h => {
            const hora   = h.data_hora.split(' ')[1].substring(0, 5);
            const priTag = h.reservado_prioritario
                ? '<span class="tag tag-prioridade" style="font-size:0.75rem">Prioritário</span>'
                : '';
            html += `
                <div class="card-horario"
                     role="button"
                     tabindex="0"
                     aria-label="Horário ${hora}, ${h.especialidade}, Dr(a). ${h.medico}"
                     data-id="${h.id}"
                     data-hora="${hora}"
                     data-esp="${h.especialidade}"
                     data-med="${h.medico}">
                    <div class="hora">${hora}</div>
                    <div class="data">${h.especialidade}</div>
                    <div class="info">Dr(a). ${h.medico}</div>
                    <div class="mt-1">${priTag}</div>
                </div>`;
        });
        html += '</div></div>';
    }

    grade.innerHTML = html;

    grade.querySelectorAll('.card-horario').forEach(card => {
        const selecionar = () => {
            grade.querySelectorAll('.card-horario').forEach(c => c.classList.remove('selecionado'));
            card.classList.add('selecionado');
            horarioSelecionado = parseInt(card.dataset.id);
            slotInfo = {
                hora: card.dataset.hora,
                esp:  card.dataset.esp,
                med:  card.dataset.med,
            };
            atualizarBotaoAgendar();
        };
        card.addEventListener('click', selecionar);
        card.addEventListener('keydown', e => {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); selecionar(); }
        });
    });
}

function atualizarBotaoAgendar() {
    const btn      = document.getElementById('btn-agendar');
    const barra    = document.getElementById('barra-confirmar');
    const btnBarra = document.getElementById('btn-agendar-barra');
    const barraHora    = document.getElementById('barra-hora');
    const barraDetalhe = document.getElementById('barra-detalhe');
    const btnAudio = document.getElementById('btn-audio');

    if (btn) btn.disabled = !horarioSelecionado;
    if (btnBarra) btnBarra.disabled = !horarioSelecionado;

    if (barra) {
        if (horarioSelecionado && slotInfo) {
            barraHora.textContent    = slotInfo.hora;
            barraDetalhe.textContent = `${slotInfo.esp} — Dr(a). ${slotInfo.med}`;
            barra.classList.add('visivel');
            if (btnAudio) btnAudio.style.bottom = '5.5rem';
        } else {
            barra.classList.remove('visivel');
            if (btnAudio) btnAudio.style.bottom = '';
        }
    }
}

async function confirmarAgendamento() {
    if (!horarioSelecionado) return;

    const alerta   = document.getElementById('alerta-agendamento');
    const btn      = document.getElementById('btn-agendar');
    const btnBarra = document.getElementById('btn-agendar-barra');
    btn.disabled = true;
    if (btnBarra) btnBarra.disabled = true;

    const res = await API.post('/agendamentos.php?acao=criar', { horario_id: horarioSelecionado });

    if (!res.ok) {
        exibirAlerta(alerta, res.erro);
        btn.disabled = false;
        if (btnBarra) btnBarra.disabled = false;
        return;
    }

    window.location.href = `/meu-agendamento.html?protocolo=${res.dados.protocolo}&novo=1`;
}

document.addEventListener('DOMContentLoaded', async () => {
    const sessao = await verificarSessao('paciente');
    if (!sessao) return;

    if (sessao.primeiro_acesso) {
        window.location.href = '/trocar-senha.html';
        return;
    }

    await carregarFiltros();
    await carregarHorarios();

    const selEsp = document.getElementById('filtro-especialidade');
    const selMed = document.getElementById('filtro-medico');

    function nomeEspSelecionada() {
        const opt = selEsp.options[selEsp.selectedIndex];
        return opt && opt.value ? opt.text : '';
    }

    selEsp.addEventListener('change', () => {
        const nomeEsp   = nomeEspSelecionada();
        const filtrados = nomeEsp
            ? todosMedicos.filter(m => m.especialidade === nomeEsp)
            : todosMedicos;
        preencherMedicos(filtrados);
        if (filtrados.length === 1) {
            selMed.value = String(filtrados[0].id);
        }
        carregarHorarios();
    });

    selMed.addEventListener('change', () => {
        const medId = selMed.value;
        if (medId) {
            const med = todosMedicos.find(m => String(m.id) === medId);
            if (med) {
                const optEsp = Array.from(selEsp.options).find(o => o.text === med.especialidade);
                if (optEsp) selEsp.value = optEsp.value;
                const filtrados = todosMedicos.filter(m => m.especialidade === med.especialidade);
                preencherMedicos(filtrados);
                selMed.value = medId;
            }
        }
        carregarHorarios();
    });

    document.getElementById('btn-agendar').addEventListener('click', confirmarAgendamento);
    document.getElementById('btn-agendar-barra').addEventListener('click', confirmarAgendamento);
});
