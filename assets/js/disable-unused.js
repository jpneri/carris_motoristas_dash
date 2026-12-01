// Desabilitar funcionalidades não utilizadas
(function() {
    'use strict';
    
    // Desabilitar fullcalendar se não há elemento calendar
    if (!document.getElementById('calendar')) {
        // Remover ou desabilitar scripts do fullcalendar
        var fullcalendarScripts = document.querySelectorAll('script[src*="fullcalendar"]');
        fullcalendarScripts.forEach(function(script) {
            script.remove();
        });
        
        // Desabilitar inicialização do fullcalendar
        if (window.fullCalender) {
            window.fullCalender = function() {
                // Função vazia para evitar erros
            };
        }
        
        // Desabilitar FullCalendar globalmente
        if (window.FullCalendar) {
            window.FullCalendar = undefined;
        }
        
        // Interceptar tentativas de criar FullCalendar
        window.FullCalendar = {
            Calendar: function() {
                console.log('FullCalendar disabled - no calendar element found');
                return {
                    render: function() {},
                    addEvent: function() {},
                    removeEvent: function() {},
                    unselect: function() {}
                };
            }
        };
    }
    
    // Desabilitar requisições para recursos externos desnecessários
    var originalFetch = window.fetch;
    if (originalFetch) {
        window.fetch = function(url, options) {
            if (url && url.includes('dzassets.s3.amazonaws.com')) {
                return Promise.reject(new Error('Resource disabled'));
            }
            return originalFetch.call(this, url, options);
        };
    }
    
    // Interceptar XMLHttpRequest para recursos externos
    var originalXHR = window.XMLHttpRequest;
    window.XMLHttpRequest = function() {
        var xhr = new originalXHR();
        var originalOpen = xhr.open;
        xhr.open = function(method, url, async, user, password) {
            if (url && url.includes('dzassets.s3.amazonaws.com')) {
                // Bloquear requisições para recursos externos desnecessários
                return;
            }
            return originalOpen.call(this, method, url, async, user, password);
        };
        return xhr;
    };
    
    // Interceptar scripts injetados dinamicamente via appendChild/append
    var originalAppendChild = Element.prototype.appendChild;
    Element.prototype.appendChild = function(child) {
        if (child && child.tagName === 'SCRIPT' && child.src && child.src.includes('dzassets.s3.amazonaws.com')) {
            console.log('Script bloqueado:', child.src);
            return child; // Retorna o elemento sem adicionar ao DOM
        }
        return originalAppendChild.call(this, child);
    };
    
    // Interceptar scripts injetados via innerHTML/outerHTML
    var originalInsertAdjacentHTML = Element.prototype.insertAdjacentHTML;
    Element.prototype.insertAdjacentHTML = function(position, html) {
        if (html && html.includes('dzassets.s3.amazonaws.com')) {
            console.log('Script bloqueado via insertAdjacentHTML');
            return;
        }
        return originalInsertAdjacentHTML.call(this, position, html);
    };
    
    // Interceptar scripts injetados via jQuery append/prepend
    if (window.jQuery) {
        var originalAppend = jQuery.fn.append;
        jQuery.fn.append = function() {
            var args = Array.prototype.slice.call(arguments);
            args.forEach(function(arg) {
                if (typeof arg === 'string' && arg.includes('dzassets.s3.amazonaws.com')) {
                    console.log('Script bloqueado via jQuery.append');
                    return;
                }
            });
            return originalAppend.apply(this, arguments);
        };
    }
})();
