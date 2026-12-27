(function(){
	var base=astseoRobots.base;
	var textarea=document.getElementById("astute_robots_txt_custom");
	var preview=document.getElementById("astute-robots-preview");
	var resetBtn=document.getElementById("astute-robots-reset");

	function updatePreview(){
		var custom=(textarea?textarea.value.trim():"");
		preview.textContent=base+(custom?"\n\n"+custom:"");
	}

	if(textarea){
		textarea.addEventListener("input",updatePreview);
	}

	if(resetBtn){
		resetBtn.addEventListener("click",function(){
			if(!confirm(astseoRobots.confirmReset)){return;}
			if(textarea)textarea.value="";
			updatePreview();
		});
	}
})();
