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
			if(response.status === 404) return null; // nothing scrobbled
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

function lfm_display_currently_playing(){
	const currently_playing_outputs = document.querySelectorAll(".lfm_currently_playing");
	if(!currently_playing_outputs.length) return;

	lfm_recent.nowPlaying().then(function(result){
		for(let i = 0; i < currently_playing_outputs.length; i++){
			const el = currently_playing_outputs[i];
			if(!result){
				el.textContent = "Nothing playing right now";
				continue;
			}
			lfm_render(el, result);
		}
	}).catch(function(error){
		// Leave any previously rendered track in place on a transient error.
		console.error("Last.fm now playing error:", error);
	});
}

function lfm_init(){
	lfm_display_currently_playing();
	setInterval(function(){
		// Don't poll while the tab is in the background.
		if(document.hidden) return;
		lfm_display_currently_playing();
	}, 90000);

	// Refresh promptly when the user returns to a backgrounded tab.
	document.addEventListener("visibilitychange", function(){
		if(!document.hidden) lfm_display_currently_playing();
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
