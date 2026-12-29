let done_once = false;

function load() {
    if (done_once) {
        window.location.replace(document.getElementById("redirect_link").href);
    }
    done_once = true;
};

document.addEventListener('DOMContentLoaded',function(){
    const css_image = new Image();
    css_image.src = document.body.style.backgroundImage.slice(4,-1).replaceAll("\"","");
    css_image.onload = load;
    css_image.onerror = load;

    const image = document.getElementById("img");
    if (image){
        image.onload = load;
        image.onerror = load;
    }
});