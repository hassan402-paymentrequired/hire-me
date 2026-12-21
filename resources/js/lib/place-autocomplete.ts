/**
 * Address suggestions for our own inputs, built on Places API (New).
 *
 * Google no longer gives new API keys the legacy `places.Autocomplete` widget, and its
 * replacement `PlaceAutocompleteElement` opens a full-screen, unstyled overlay on phones.
 * This attaches a small dropdown to an existing input instead, and hands back the chosen
 * place in the legacy `PlaceResult` shape so existing fill-in code keeps working.
 */

type AttachOptions = {
    /** Two-letter region codes to limit results to, e.g. ['ng']. */
    countries?: string[];
};

const DEBOUNCE_MS = 250;
const MIN_CHARS = 3;

/**
 * Converts a Places API (New) place into the legacy PlaceResult fields our forms read.
 */
function toLegacyPlace(
    place: google.maps.places.Place,
): google.maps.places.PlaceResult {
    return {
        formatted_address: place.formattedAddress ?? undefined,
        address_components: (place.addressComponents ?? []).map(
            (component) => ({
                long_name: component.longText ?? '',
                short_name: component.shortText ?? '',
                types: component.types,
            }),
        ),
        geometry: place.location ? { location: place.location } : undefined,
    };
}

/**
 * Shows place suggestions under `input` while the user types. Calls `onPlace` with the
 * picked place. Returns a cleanup function that removes the dropdown and listeners.
 */
export function attachPlaceAutocomplete(
    input: HTMLInputElement,
    onPlace: (place: google.maps.places.PlaceResult) => void,
    options: AttachOptions = {},
): () => void {
    const places = window.google?.maps?.places;

    if (!places?.AutocompleteSuggestion) {
        return () => {};
    }

    // `pac-container` keeps the existing styles and the dialogs' outside-click checks.
    const list = document.createElement('div');
    list.className =
        'pac-container fixed hidden overflow-hidden bg-white py-1 text-ink';
    list.setAttribute('role', 'listbox');
    document.body.appendChild(list);

    let suggestions: google.maps.places.PlacePrediction[] = [];
    let activeIndex = -1;
    let sessionToken = new places.AutocompleteSessionToken();
    let debounceTimer: ReturnType<typeof setTimeout> | undefined;
    let requestId = 0;

    const position = () => {
        const rect = input.getBoundingClientRect();
        list.style.top = `${rect.bottom}px`;
        list.style.left = `${rect.left}px`;
        list.style.width = `${rect.width}px`;
    };

    const close = () => {
        list.classList.add('hidden');
        activeIndex = -1;
    };

    const render = () => {
        list.replaceChildren();

        if (suggestions.length === 0) {
            close();

            return;
        }

        suggestions.forEach((prediction, index) => {
            const item = document.createElement('div');
            item.className = `pac-item flex flex-col ${index === activeIndex ? 'bg-mint' : 'hover:bg-paper'}`;
            item.setAttribute('role', 'option');

            const main = document.createElement('span');
            main.className = 'truncate font-medium';
            main.textContent =
                prediction.mainText?.text ?? prediction.text.text;

            const secondary = document.createElement('span');
            secondary.className = 'truncate text-xs text-moss';
            secondary.textContent = prediction.secondaryText?.text ?? '';

            item.append(main, secondary);
            item.addEventListener('pointerdown', (event) => {
                // Keep focus in the input and stop open dialogs treating this as an outside click.
                event.preventDefault();
                event.stopPropagation();
                void select(index);
            });
            list.appendChild(item);
        });

        position();
        list.classList.remove('hidden');
    };

    const select = async (index: number) => {
        const prediction = suggestions[index];

        if (!prediction) {
            return;
        }

        suggestions = [];
        close();
        input.value = prediction.text.text;

        try {
            const place = prediction.toPlace();
            await place.fetchFields({
                fields: ['addressComponents', 'formattedAddress', 'location'],
            });
            onPlace(toLegacyPlace(place));
        } catch (error) {
            console.error('Could not load the chosen place', error);
        } finally {
            sessionToken = new places.AutocompleteSessionToken();
        }
    };

    const fetchSuggestions = async (text: string) => {
        const currentRequest = ++requestId;

        try {
            const response =
                await places.AutocompleteSuggestion.fetchAutocompleteSuggestions(
                    {
                        input: text,
                        sessionToken,
                        ...(options.countries?.length
                            ? { includedRegionCodes: options.countries }
                            : {}),
                    },
                );

            // Ignore replies for text the user has already changed.
            if (currentRequest !== requestId) {
                return;
            }

            suggestions = response.suggestions
                .map((suggestion) => suggestion.placePrediction)
                .filter(
                    (
                        prediction,
                    ): prediction is google.maps.places.PlacePrediction =>
                        prediction !== null,
                );
            activeIndex = -1;
            render();
        } catch (error) {
            console.error('Could not load address suggestions', error);
        }
    };

    const onInput = () => {
        clearTimeout(debounceTimer);
        const text = input.value.trim();

        if (text.length < MIN_CHARS) {
            requestId++;
            suggestions = [];
            close();

            return;
        }

        debounceTimer = setTimeout(() => {
            void fetchSuggestions(text);
        }, DEBOUNCE_MS);
    };

    const onKeyDown = (event: KeyboardEvent) => {
        if (list.classList.contains('hidden') || suggestions.length === 0) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            activeIndex =
                (activeIndex + step + suggestions.length) % suggestions.length;
            render();
        } else if (event.key === 'Enter' && activeIndex >= 0) {
            event.preventDefault();
            void select(activeIndex);
        } else if (event.key === 'Escape') {
            // Close the list without closing a surrounding dialog.
            event.preventDefault();
            event.stopPropagation();
            close();
        }
    };

    const onBlur = () => close();
    const onViewportChange = () => {
        if (!list.classList.contains('hidden')) {
            position();
        }
    };

    input.addEventListener('input', onInput);
    input.addEventListener('keydown', onKeyDown);
    input.addEventListener('blur', onBlur);
    window.addEventListener('resize', onViewportChange);
    window.addEventListener('scroll', onViewportChange, true);

    return () => {
        clearTimeout(debounceTimer);
        input.removeEventListener('input', onInput);
        input.removeEventListener('keydown', onKeyDown);
        input.removeEventListener('blur', onBlur);
        window.removeEventListener('resize', onViewportChange);
        window.removeEventListener('scroll', onViewportChange, true);
        list.remove();
    };
}
