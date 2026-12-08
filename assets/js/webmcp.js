/**
 * WebMCP: oferece as consultas públicas do site ao agente de IA do navegador.
 * Sem suporte no navegador, não faz nada.
 */
(function () {
	'use strict';

	var cfg = window.imobWebMcp;
	// A API foi de navigator para document; navegadores antigos ainda usam a primeira.
	var ctx = document.modelContext || navigator.modelContext;
	if (!cfg || !ctx || typeof ctx.registerTool !== 'function') {
		return;
	}

	function run(name, input, signal) {
		var url = new URL(cfg.urls[name]);
		var args = typeof input === 'string' ? JSON.parse(input || '{}') : input || {};
		Object.keys(args).forEach(function (key) {
			if (args[key] !== null && args[key] !== undefined && args[key] !== '') {
				url.searchParams.set(key, args[key]);
			}
		});
		return fetch(url, { credentials: 'omit', signal: signal }).then(function (res) {
			return res.json().then(function (data) {
				return {
					content: [{ type: 'text', text: res.ok ? data.markdown || JSON.stringify(data) : data.message }],
					isError: !res.ok
				};
			});
		});
	}

	cfg.tools.forEach(function (tool) {
		try {
			var done = ctx.registerTool({
				name: tool.name,
				title: tool.title,
				description: tool.description,
				inputSchema: tool.inputSchema,
				annotations: { readOnlyHint: true },
				execute: function (input, options) {
					return run(tool.name, input, options && options.signal);
				}
			});
			if (done && done.catch) {
				done.catch(function () {});
			}
		} catch (e) {
			// Nome já registrado ou versão incompatível da API: segue com as demais.
		}
	});
})();
