{{--
    Switches between the merchant overview and the four merchants in place, like live's traderObj: the header picture
    animates to the merchant's part (or back to the four quadrants) and the merchant's content is loaded below it
    (the merchant's own URL with ajax=1 returns only the content). The URL follows with history.pushState, so
    back / forward and reloads work. Content scripts that bind outside their own elements unbind on "merchantleave".
--}}
@php
    $switcherTraders = array_map(fn (array $t): array => ['url' => $t['url'], 'title' => $t['title'], 'position' => $t['position'], 'side' => $t['side']], $traders);
@endphp
<script type="text/javascript">
    (function ($) {
        var traders = @json($switcherTraders);
        var overviewUrl = @json(route('merchant.index'));
        var overviewPosition = '-273px 0px';
        var overviewHeight = '470px';
        var detailHeight = '250px';
        var duration = 500;
        var current = @json($trader);
        var busy = false;

        var $planet = $('#planet');
        var $content = $('#js_traderContent');
        var $headerText = $('#header_text');
        var $back = $headerText.find('.back_to_overview');
        var $corners = $('#traderOverview').find('.c-left, .c-right');
        var $loading = $('#loadingOverlay');
        var hoverClasses = $.map(traders, function (t, key) { return key + '_link_hover'; }).join(' ');

        function pathOf(url) {
            var a = document.createElement('a');
            a.href = url;
            return a.pathname.replace(/\/+$/, '') || '/';
        }

        // The merchant shown for the current URL, null for the overview.
        function traderOfLocation() {
            var path = pathOf(window.location.href);
            for (var key in traders) {
                if (traders.hasOwnProperty(key) && pathOf(traders[key].url) === path) {
                    return key;
                }
            }
            return null;
        }

        // Planet and moon links in the sidebar keep the merchant open after switching planets.
        function syncPlanetLinks(url) {
            var path = pathOf(url);
            $('a.planetlink, a.moonlink').each(function () {
                var a = document.createElement('a');
                a.href = this.href;
                a.pathname = path;
                this.href = a.href;
            });
        }

        // Header items of the content (the resource market's "Trade" slot) belong into the header picture.
        function adoptHeaderItems() {
            $content.find('.js_traderHeaderSlot').appendTo($planet);
        }

        function hideTooltips() {
            if (typeof Tipped !== 'undefined' && typeof Tipped.hideAll === 'function') {
                Tipped.hideAll();
            }
        }

        function showDetailHeader(key) {
            var t = traders[key];
            $corners.addClass('c-small').show();
            $back.removeClass('left right').addClass(t.side).css('display', 'inline');
            $headerText.find('h2').text(t.title);
            $headerText.show();
        }

        function enter(key, animate, done) {
            var t = traders[key];
            var overlayClass = key;
            $loading.addClass(overlayClass).show();
            $.ajax({url: t.url, data: {ajax: 1}, dataType: 'html', cache: false}).done(function (html) {
                $loading.hide().removeClass(overlayClass);
                $('.js_trader').removeClass(hoverClasses).hide();
                $planet.addClass('detail');
                var finish = function () {
                    showDetailHeader(key);
                    $content.html(html);
                    adoptHeaderItems();
                    if (typeof initTooltips === 'function') {
                        initTooltips();
                    }
                    done();
                };
                if (animate) {
                    $corners.hide();
                    $planet.animate({backgroundPosition: t.position, height: detailHeight}, duration, finish);
                } else {
                    $planet.css({'background-position': t.position, height: detailHeight});
                    finish();
                }
            }).fail(function () {
                window.location.href = t.url;
            });
        }

        function leave(animate, done) {
            $(document).trigger('merchantleave');
            $content.find('.activeSlider').removeClass('activeSlider');
            $content.empty();
            $planet.find('#slot01, .js_traderHeaderSlot').remove();
            $headerText.find('h2').empty();
            $headerText.hide();
            $back.hide();
            $corners.hide().removeClass('c-small');
            var finish = function () {
                $planet.find('h2').show();
                $planet.removeClass('detail');
                $corners.show();
                $('.js_trader').removeClass(hoverClasses).show();
                done();
            };
            if (animate) {
                $planet.find('h2').hide();
                $planet.animate({backgroundPosition: overviewPosition, height: overviewHeight}, duration, finish);
            } else {
                $planet.css({'background-position': overviewPosition, height: overviewHeight});
                finish();
            }
        }

        function settle() {
            busy = false;
            // Back / forward used during the animation: follow the URL.
            var wanted = traderOfLocation();
            if (wanted !== current) {
                go(wanted, false);
            }
        }

        function go(key, push) {
            if (busy || key === current) {
                return;
            }
            busy = true;
            hideTooltips();
            var url = key !== null ? traders[key].url : overviewUrl;
            if (push) {
                window.history.pushState({merchant: key}, '', url);
            }
            syncPlanetLinks(url);

            var toTrader = function () {
                if (key === null) {
                    settle();
                    return;
                }
                enter(key, true, function () {
                    current = key;
                    settle();
                });
            };
            if (current !== null) {
                leave(true, function () {
                    current = null;
                    toTrader();
                });
            } else {
                toTrader();
            }
        }

        adoptHeaderItems();

        // Hover pictures of the four quadrants.
        $('.js_trader').on('mouseenter', function () {
            $(this).addClass($(this).data('trader') + '_link_hover');
        }).on('mouseleave', function () {
            $(this).removeClass(hoverClasses);
        });
        // The small switch icon lights up the header.
        $headerText.find('.small_back_to_overview').on('mouseenter', function () {
            $headerText.css('background-position', '0 -250px');
        }).on('mouseleave', function () {
            $headerText.css('background-position', '0 0');
        });

        if (!window.history || typeof window.history.pushState !== 'function') {
            return;
        }

        window.history.replaceState({merchant: current}, '', window.location.href);

        $('#traderOverview').on('click', '.js_trader', function (e) {
            if (e.which > 1 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }
            e.preventDefault();
            go($(this).data('trader'), true);
        }).on('click', '#planet .js_backToOverview', function (e) {
            if (e.which > 1 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }
            e.preventDefault();
            go(null, true);
        });

        $(window).on('popstate', function () {
            go(traderOfLocation(), false);
        });
    })(jQuery);
</script>
