CAS authentication plugin: deprecated
=====================================

The CAS authentication plugin is deprecated and will be removed in a future
release. The supported ways to sign in are the LDAP, ActiveDirectory, SAML
and Shibboleth plugins and the OAuth2 login.

What the plugin does
--------------------

It signs users in through an Apereo CAS server, using the bundled phpCAS
1.3.8.

What to use instead
-------------------

Apereo CAS can act as a SAML2 or OpenID Connect identity provider. Connect
it with the SAML plugin or the OAuth2 login.

See the authentication chapters of the documentation:
https://librebooking.readthedocs.io/

While the plugin is still shipped, LibreBooking writes an error to the log
on each request that loads it.

If you depend on this plugin and none of the alternatives works for you,
please open an issue at https://github.com/LibreBooking/librebooking/issues
and describe your setup.
