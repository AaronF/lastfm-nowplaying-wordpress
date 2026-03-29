const lfm_recent = {
	nowPlaying: function(){
		const body = new URLSearchParams({
			action: "lastfm_currently_playing",
			nonce:  lastfm_recent.nonce,
		});

		return fetch(lastfm_recent.ajax_url, {
			method:  "POST",
			headers: { "Content-Type": "application/x-www-form-urlencoded" },
			body:    body.toString(),
		}).then(function(response){
			if(!response.ok) throw new Error("Request failed: " + response.status);
			return response.json();
		});
	}
};

window.addEventListener("load", function(){
	function lfm_display_currently_playing(){
		const currently_playing_outputs = document.querySelectorAll(".lfm_currently_playing");
		if(!currently_playing_outputs.length) return;

		lfm_recent.nowPlaying().then(function(result){
			for(let i = 0; i < currently_playing_outputs.length; i++){
				const el = currently_playing_outputs[i];
				if(result.elapsed_time != null){
					el.innerHTML = result.name + " by " + result.artist + " - " + result.elapsed_time;
				} else {
					el.innerHTML = result.name + " by " + result.artist;
				}
			}
		}).catch(function(error){
			console.error("Last.fm now playing error:", error);
		});
	}

	lfm_display_currently_playing();
	setInterval(lfm_display_currently_playing, 90000);
});
