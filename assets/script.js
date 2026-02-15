document.addEventListener('DOMContentLoaded', () => {
  const videos = document.querySelectorAll('.ior-protected-video video');
  videos.forEach((video) => {
    video.addEventListener('contextmenu', (event) => event.preventDefault());

    video.addEventListener('keydown', (event) => {
      const forbidden = ['s', 'S', 'p', 'P'];
      if ((event.ctrlKey || event.metaKey) && forbidden.includes(event.key)) {
        event.preventDefault();
      }
    });
  });
});
