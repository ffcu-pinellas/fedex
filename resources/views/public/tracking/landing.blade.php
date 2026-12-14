@php
    /*
     * FedEx tracking landing hero widget.
     *
     * Rebuilt from the live FedEx tracking landing module (/wtrk/landing-page/),
     * whose markup is client-rendered and was not captured in the mirror. It is
     * injected into the localized mirror landing page at the original
     * `trackingLandingContainer_v1` mount point, directly below the real
     * breadcrumb + H1 and above the real "Take control of your deliveries"
     * section.
     *
     * All forms are plain GET -> /portal/track so tracking works natively with
     * JavaScript disabled. tracking-landing.js only adds tab switching, the
     * mobile tab select and the enabled state of the grey TRACK button.
     */
    $isEs = app()->getLocale() === 'es';
    $t = $isEs ? [
        'select_tab' => 'Seleccione una pestaña*',
        'tablist' => 'Opciones de rastreo',
        'tab_number' => 'Número de rastreo',
        'tab_reference' => 'Rastrear por referencia',
        'tab_tcn' => 'Rastrear por TCN',
        'tab_pod' => 'Obtener comprobante de entrega',
        'copy_number' => 'Ingrese hasta 30 números de rastreo de FedEx, de etiqueta de puerta o de pedido de FedEx Office (uno por línea).',
        'label_number' => 'Número de rastreo*',
        'help' => '¿NECESITA AYUDA?',
        'track' => 'RASTREAR',
        'reference_heading' => 'Ingrese su número de referencia o números de orden de compra.',
        'label_reference' => 'Número de referencia*',
        'label_country' => 'País/territorio de destino*',
        'label_account' => 'Número de cuenta (recomendado)',
        'label_postal' => 'Código postal de destino',
        'label_ship_date' => 'Fecha de envío',
        'tcn_heading' => 'Ingrese su Número de Control de Transporte (TCN) para pedidos gubernamentales.',
        'tcn_sub' => 'No use espacios ni las letras “TCN” antes del número.',
        'label_tcn' => 'Ingrese TCN o número de rastreo*',
        'label_ship_date_required' => 'Fecha de envío*',
        'tcn_hint' => 'Ingrese la fecha de envío si el paquete se envió hace más de 14 días.',
        'required' => 'Este campo es obligatorio.',
        'pod_heading' => 'Ingrese el número de rastreo para obtener el comprobante de entrega.',
        'pod_copy' => 'El comprobante de entrega se muestra para envíos entregados cuando se capturó una foto o firma.',
    ] : [
        'select_tab' => 'Select a tab*',
        'tablist' => 'Tracking options',
        'tab_number' => 'Tracking number',
        'tab_reference' => 'Track by reference',
        'tab_tcn' => 'Track by TCN',
        'tab_pod' => 'Obtain proof of delivery',
        'copy_number' => 'Enter up to 30 of your FedEx tracking, door tag, or FedEx Office order numbers (one per line).',
        'label_number' => 'Tracking number*',
        'help' => 'NEED HELP?',
        'track' => 'TRACK',
        'reference_heading' => 'Enter your reference number or purchase order numbers.',
        'label_reference' => 'Reference number*',
        'label_country' => 'Destination country/territory*',
        'label_account' => 'Account number (recommended)',
        'label_postal' => 'Destination postal code',
        'label_ship_date' => 'Ship date',
        'tcn_heading' => 'Enter your Transportation Control Number (TCN) for government orders.',
        'tcn_sub' => 'Do not use any spaces or the letters “TCN” preceding the number.',
        'label_tcn' => 'Enter TCN or tracking number*',
        'label_ship_date_required' => 'Ship date*',
        'tcn_hint' => 'Please enter the ship date if the package was shipped more than 14 days ago.',
        'required' => 'This field is required.',
        'pod_heading' => 'Enter the tracking number to obtain proof of delivery.',
        'pod_copy' => 'Proof of delivery is shown for delivered shipments when a photo or signature was captured.',
    ];
    $langField = $isEs ? '<input type="hidden" name="lang" value="es">' : '';
    $countries = [
        'US' => $isEs ? 'Estados Unidos' : 'United States',
        'CA' => $isEs ? 'Canadá' : 'Canada',
        'MX' => $isEs ? 'México' : 'Mexico',
        'GB' => $isEs ? 'Reino Unido' : 'United Kingdom',
        'AU' => $isEs ? 'Australia' : 'Australia',
        'DE' => $isEs ? 'Alemania' : 'Germany',
        'FR' => $isEs ? 'Francia' : 'France',
        'JP' => $isEs ? 'Japón' : 'Japan',
        'CN' => $isEs ? 'China' : 'China',
        'IN' => $isEs ? 'India' : 'India',
        'BR' => $isEs ? 'Brasil' : 'Brazil',
    ];
@endphp
<div class="trackingLandingContainer_v1 trk-landing-container">
    <section class="trk-landing" aria-label="{{ $isEs ? 'Rastrear envíos de FedEx' : 'Track your FedEx shipments' }}">
        <label class="trk-landing__select-label" for="trk-tab-select">{{ $t['select_tab'] }}</label>
        <div class="trk-landing__select-wrap">
            <select id="trk-tab-select" class="trk-landing__select" data-trk-tab-select aria-label="{{ $t['select_tab'] }}">
                <option value="number">{{ $t['tab_number'] }}</option>
                <option value="reference">{{ $t['tab_reference'] }}</option>
                <option value="tcn">{{ $t['tab_tcn'] }}</option>
                <option value="pod">{{ $t['tab_pod'] }}</option>
            </select>
        </div>

        <div class="trk-landing__tabs" role="tablist" aria-label="{{ $t['tablist'] }}">
            <button type="button" class="trk-landing__tab is-active" id="trk-tab-number" role="tab" aria-selected="true" aria-controls="trk-panel-number" data-trk-tab="number">{{ $t['tab_number'] }}</button>
            <button type="button" class="trk-landing__tab" id="trk-tab-reference" role="tab" aria-selected="false" aria-controls="trk-panel-reference" data-trk-tab="reference" tabindex="-1">{{ $t['tab_reference'] }}</button>
            <button type="button" class="trk-landing__tab" id="trk-tab-tcn" role="tab" aria-selected="false" aria-controls="trk-panel-tcn" data-trk-tab="tcn" tabindex="-1">{{ $t['tab_tcn'] }}</button>
            <button type="button" class="trk-landing__tab" id="trk-tab-pod" role="tab" aria-selected="false" aria-controls="trk-panel-pod" data-trk-tab="pod" tabindex="-1">{{ $t['tab_pod'] }}</button>
        </div>

        <div class="trk-landing__panels">
            {{-- Tracking number --}}
            <div class="trk-landing__panel is-active" id="trk-panel-number" role="tabpanel" aria-labelledby="trk-tab-number" data-trk-panel="number">
                <form class="trk-landing__form" method="GET" action="/portal/track" data-trk-landing-form="number" role="search">
                    {!! $langField !!}
                    <p class="trk-landing__copy" id="trk-landing-number-hint">{{ $t['copy_number'] }}</p>
                    <div class="trk-landing__field">
                        <label class="trk-landing__label" for="trk-landing-number">{{ $t['label_number'] }}</label>
                        <textarea class="trk-landing__input" id="trk-landing-number" name="number" rows="1" autocomplete="off" autocapitalize="characters" spellcheck="false" required aria-describedby="trk-landing-number-hint" data-trk-numbers></textarea>
                    </div>
                    <div class="trk-landing__actions">
                        <a class="trk-landing__help" href="/portal/support">{{ $t['help'] }}</a>
                        <button type="submit" class="trk-landing__submit" data-trk-submit>{{ $t['track'] }}</button>
                    </div>
                </form>
            </div>

            {{-- Track by reference --}}
            <div class="trk-landing__panel" id="trk-panel-reference" role="tabpanel" aria-labelledby="trk-tab-reference" data-trk-panel="reference" hidden>
                <form class="trk-landing__form" method="GET" action="/portal/track" data-trk-landing-form="reference">
                    {!! $langField !!}
                    <p class="trk-landing__copy">{{ $t['reference_heading'] }}</p>
                    <div class="trk-landing__field">
                        <label class="trk-landing__label" for="trk-landing-reference">{{ $t['label_reference'] }}</label>
                        <input class="trk-landing__input" id="trk-landing-reference" name="reference" type="text" autocomplete="off" spellcheck="false" required>
                    </div>
                    <div class="trk-landing__grid">
                        <div class="trk-landing__field">
                            <label class="trk-landing__label" for="trk-landing-country">{{ $t['label_country'] }}</label>
                            <select class="trk-landing__input trk-landing__select-input" id="trk-landing-country" name="destinationCountry" required>
                                @foreach($countries as $code => $name)
                                    <option value="{{ $code }}" @selected($code === 'US')>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="trk-landing__field">
                            <label class="trk-landing__label" for="trk-landing-account">{{ $t['label_account'] }}</label>
                            <input class="trk-landing__input" id="trk-landing-account" name="accountNumber" type="text" autocomplete="off" inputmode="numeric">
                        </div>
                        <div class="trk-landing__field">
                            <label class="trk-landing__label" for="trk-landing-postal">{{ $t['label_postal'] }}</label>
                            <input class="trk-landing__input" id="trk-landing-postal" name="postalCode" type="text" autocomplete="postal-code">
                        </div>
                        <div class="trk-landing__field">
                            <label class="trk-landing__label" for="trk-landing-ref-date">{{ $t['label_ship_date'] }}</label>
                            <input class="trk-landing__input" id="trk-landing-ref-date" name="shipDate" type="date">
                        </div>
                    </div>
                    <div class="trk-landing__actions">
                        <a class="trk-landing__help" href="/portal/support">{{ $t['help'] }}</a>
                        <button type="submit" class="trk-landing__submit" data-trk-submit>{{ $t['track'] }}</button>
                    </div>
                </form>
            </div>

            {{-- Track by TCN --}}
            <div class="trk-landing__panel" id="trk-panel-tcn" role="tabpanel" aria-labelledby="trk-tab-tcn" data-trk-panel="tcn" hidden>
                <form class="trk-landing__form" method="GET" action="/portal/track" data-trk-landing-form="tcn">
                    {!! $langField !!}
                    <p class="trk-landing__copy">{{ $t['tcn_heading'] }}</p>
                    <p class="trk-landing__subcopy">{{ $t['tcn_sub'] }}</p>
                    <div class="trk-landing__grid trk-landing__grid--tcn">
                        <div class="trk-landing__field">
                            <label class="trk-landing__label" for="trk-landing-tcn">{{ $t['label_tcn'] }}</label>
                            <input class="trk-landing__input" id="trk-landing-tcn" name="tcn" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                        </div>
                        <div class="trk-landing__field">
                            <label class="trk-landing__label" for="trk-landing-tcn-date">{{ $t['label_ship_date_required'] }}</label>
                            <input class="trk-landing__input" id="trk-landing-tcn-date" name="shipDate" type="date" value="{{ date('Y-m-d') }}" required>
                        </div>
                    </div>
                    <p class="trk-landing__hint">{{ $t['tcn_hint'] }}</p>
                    <div class="trk-landing__actions">
                        <a class="trk-landing__help" href="/portal/support">{{ $t['help'] }}</a>
                        <button type="submit" class="trk-landing__submit" data-trk-submit>{{ $t['track'] }}</button>
                    </div>
                </form>
            </div>

            {{-- Obtain proof of delivery: submits the tracking number to the
                 results page, which shows the POD photo/signature block for
                 delivered shipments when POD media was captured. --}}
            <div class="trk-landing__panel" id="trk-panel-pod" role="tabpanel" aria-labelledby="trk-tab-pod" data-trk-panel="pod" hidden>
                <form class="trk-landing__form" method="GET" action="/portal/track" data-trk-landing-form="pod">
                    {!! $langField !!}
                    <p class="trk-landing__copy">{{ $t['pod_heading'] }}</p>
                    <div class="trk-landing__field">
                        <label class="trk-landing__label" for="trk-landing-pod">{{ $t['label_number'] }}</label>
                        <input class="trk-landing__input" id="trk-landing-pod" name="number" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" required>
                    </div>
                    <p class="trk-landing__hint">{{ $t['pod_copy'] }}</p>
                    <div class="trk-landing__actions">
                        <a class="trk-landing__help" href="/portal/support">{{ $t['help'] }}</a>
                        <button type="submit" class="trk-landing__submit" data-trk-submit>{{ $t['track'] }}</button>
                    </div>
                </form>
            </div>
        </div>
    </section>
</div>
