Men's Brotherhood - Installable App (PWA) 1.4.0

App address: https://vbridgelanguage.org/brotherhood/
Needs: the Men's Brotherhood plugin (made for 1.9.0). No file of that plugin is changed.

Files
 mens-brotherhood-pwa.php  address, manifest, web page invitation
 includes/shell.php        the app window
 includes/views.php        Bible & Wisdom, My Group, App & notifications, welcome screen
 includes/api.php          place in the book, bookmarks
 includes/push.php         notifications
 includes/khmer-words.php   every Khmer word of the portal: change a word there
 includes/live.php live.js live.css  live reading: the page follows the presenter, voice in Telegram
 includes/telegram.php     tells the group and the men on Telegram when a live reading starts
 includes/delete.php       "Delete account" on the Brothers page, administrators only
 app.js app.css            tabs, installing, offline, updates
 sw-body.js                service worker, /brotherhood/ only
 offline.html              the book without internet

Stored: per man, his bookmarks, notification choices, devices and Telegram chat number. The connected Telegram group. The site's notification key.
All of it is removed when the plugin is deleted (not when it is deactivated).

Updates of the Brotherhood plugins reach the app by themselves: new screens at once, open ones within about two minutes.
Update this plugin: press Update now on the Plugins page (it reads github.com/vatanak2011/mens-brotherhood).
By hand: Plugins > Add New > Upload Plugin, then "Replace current with uploaded".
Rollback: deactivate this plugin. The web page and all members stay as they were.
Links that were copied from inside the app (/brotherhood/...) stop working while it is off.
