// Fixer de caminhos para assets dinâmicos
(function() {
    'use strict';
    
    var basePath = window.BASE_PATH || '/';
    
    // Função para corrigir caminhos
    function fixPaths() {
        // Corrigir imagens
        $('img[src*="assets/"]').each(function() {
            var src = $(this).attr('src');
            if (src && !src.startsWith('/')) {
                $(this).attr('src', basePath + src);
            }
        });
        
        // Corrigir CSS
        $('link[href*="assets/"]').each(function() {
            var href = $(this).attr('href');
            if (href && !href.startsWith('/')) {
                $(this).attr('href', basePath + href);
            }
        });
        
        // Corrigir JavaScript
        $('script[src*="assets/"]').each(function() {
            var src = $(this).attr('src');
            if (src && !src.startsWith('/')) {
                $(this).attr('src', basePath + src);
            }
        });
    }
    
    // Interceptar criação de elementos img dinamicamente
    function interceptImageCreation() {
        var originalCreateElement = document.createElement;
        document.createElement = function(tagName) {
            var element = originalCreateElement.call(document, tagName);
            if (tagName.toLowerCase() === 'img') {
                var originalSrc = Object.getOwnPropertyDescriptor(HTMLImageElement.prototype, 'src');
                Object.defineProperty(element, 'src', {
                    get: originalSrc.get,
                    set: function(value) {
                        if (value && value.includes('assets/') && !value.startsWith('/')) {
                            value = basePath + value;
                        }
                        originalSrc.set.call(this, value);
                    }
                });
            }
            return element;
        };
    }
    
    // Executar quando jQuery estiver disponível
    if (typeof $ !== 'undefined') {
        $(document).ready(function() {
            fixPaths();
            
            // Re-executar após mudanças no DOM
            setTimeout(fixPaths, 500);
            setTimeout(fixPaths, 1000);
            setTimeout(fixPaths, 2000);
            setTimeout(fixPaths, 5000);
        });
    } else {
        // Aguardar jQuery carregar
        var checkJQuery = setInterval(function() {
            if (typeof $ !== 'undefined') {
                clearInterval(checkJQuery);
                $(document).ready(function() {
                    fixPaths();
                    setTimeout(fixPaths, 500);
                    setTimeout(fixPaths, 1000);
                    setTimeout(fixPaths, 2000);
                    setTimeout(fixPaths, 5000);
                });
            }
        }, 100);
    }
    
    // Interceptar requisições AJAX
    if (typeof $ !== 'undefined') {
        $(document).ajaxComplete(function(event, xhr, settings) {
            if (settings.url && settings.url.includes('assets/') && !settings.url.startsWith('/')) {
                settings.url = basePath + settings.url;
            }
        });
    }
})();