const lfm_recent = {
	nowPlaying: function(){
		const body = new URLSearchParams({
			action: "lastfm_currently_playing",
		});

		return fetch(lastfm_recent.ajax_url, {
			method:  "POST",
			headers: { "Content-Type": "application/x-www-form-urlencoded" },
			body:    body.toString(),
		}).then(function(response){
			if(response.status === 404) return null; // nothing playing (no scrobbles, or Last.fm down with no stored track)
			if(!response.ok) throw new Error("Request failed: " + response.status);
			return response.json();
		});
	}
};

function lfm_render(el, result){
	// Build fresh DOM nodes rather than concatenating innerHTML.
	while(el.firstChild) el.removeChild(el.firstChild);

	if(result.image){
		const img = document.createElement("img");
		img.src = result.image;
		img.alt = "";
		img.className = "lfm_currently_playing_art";
		img.width = 32;
		img.height = 32;
		el.appendChild(img);
	}

	// Label + track share one flex item so they're separated by a single space,
	// while the flex `gap` still spaces the artwork away from the text.
	const textWrap = document.createElement("span");
	textWrap.className = "lfm_currently_playing_text";

	const label = document.createElement("span");
	label.className = "lfm_currently_playing_label";
	label.textContent = result.now_playing ? "Currently listening to" : "Last listened to";
	textWrap.appendChild(label);

	textWrap.appendChild(document.createTextNode(" "));

	let text = result.name + " by " + result.artist;
	if(!result.now_playing && result.elapsed_time != null){
		text += " - " + result.elapsed_time;
	}
	const track = document.createElement("span");
	track.className = "lfm_currently_playing_track";
	track.textContent = text;
	textWrap.appendChild(track);

	el.appendChild(textWrap);
}

const lfm_poll_interval = 90000;	// 90s between polls while healthy
const lfm_max_backoff = 900000;		// cap the failure backoff at 15 minutes

const lfm_state = {
	failures:		0,
	has_track:		false,	// a track is currently rendered
	in_flight:		false,
	timer:			null,
	next_poll_at:	0,
};

function lfm_schedule(delay){
	clearTimeout(lfm_state.timer);
	lfm_state.next_poll_at = Date.now() + delay;
	lfm_state.timer = setTimeout(lfm_tick, delay);
}

// Doubles the wait after each consecutive failure: 3m, 6m, 12m, then 15m.
function lfm_next_delay(){
	if(!lfm_state.failures) return lfm_poll_interval;
	return Math.min(lfm_poll_interval * Math.pow(2, lfm_state.failures), lfm_max_backoff);
}

function lfm_display_currently_playing(){
	const currently_playing_outputs = document.querySelectorAll(".lfm_currently_playing");
	if(!currently_playing_outputs.length || lfm_state.in_flight) return;

	lfm_state.in_flight = true;

	lfm_recent.nowPlaying().then(function(result){
		lfm_state.failures = 0;
		lfm_state.has_track = !!result;
		for(let i = 0; i < currently_playing_outputs.length; i++){
			const el = currently_playing_outputs[i];
			if(!result){
				el.textContent = "Nothing playing right now";
				continue;
			}
			lfm_render(el, result);
		}
	}).catch(function(error){
		lfm_state.failures++;
		console.error("Last.fm now playing error:", error);
		// Keep a track that is already showing; otherwise replace "Loading...".
		if(lfm_state.has_track) return;
		for(let i = 0; i < currently_playing_outputs.length; i++){
			currently_playing_outputs[i].textContent = "Nothing playing right now";
		}
	}).then(function(){
		lfm_state.in_flight = false;
		lfm_schedule(lfm_next_delay());
	});
}

function lfm_tick(){
	// Don't poll while the tab is in the background; check again later.
	if(document.hidden){
		lfm_schedule(lfm_next_delay());
		return;
	}
	lfm_display_currently_playing();
}

// Crawlers and headless browsers render the page but have no use for the widget.
// Every request it makes is an uncacheable call that starts all of WordPress, so
// skip it for them, and hide the span so "Loading..." isn't what they index.
// `bot` must be followed by punctuation so phones such as "CUBOT" aren't caught.
const lfm_bot_pattern = /bot[\/;)\-]|crawl|spider|lighthouse|HeadlessChrome|facebookexternalhit/i;

function lfm_init(){
	if(lfm_bot_pattern.test(navigator.userAgent)){
		const outputs = document.querySelectorAll(".lfm_currently_playing");
		for(let i = 0; i < outputs.length; i++){
			outputs[i].style.display = "none";
		}
		return;
	}

	lfm_display_currently_playing();

	// Refresh promptly when the user returns to a backgrounded tab,
	// unless we're backing off after failures and the wait isn't over.
	document.addEventListener("visibilitychange", function(){
		if(document.hidden) return;
		if(lfm_state.failures && Date.now() < lfm_state.next_poll_at) return;
		lfm_display_currently_playing();
	});
}

// Run as soon as the DOM is ready. Crucially, don't wait on the `load` event:
// LiteSpeed (and other optimisers) defer/delay this script and can inject it
// AFTER `load` has already fired, in which case a `load` listener would never
// run and the span would stay stuck on "Loading...". Checking readyState
// instead means we fire immediately when the document is already parsed.
if(document.readyState === "loading"){
	document.addEventListener("DOMContentLoaded", lfm_init);
} else {
	lfm_init();
}
